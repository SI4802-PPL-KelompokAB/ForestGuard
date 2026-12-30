import { OFFLINE_STORES, getDatabaseName, openDatabase, setStorageRole } from './db';
import { validateAndCompressPhoto, validatePhotoFile } from './photo-compressor';
import { initRangerIncidentOfflineSupport } from './ranger-incident-ui';
import { hydratePatrolIndexFromOffline, hydratePatrolShowFromOffline } from './ranger-patrol-ui';
import {
    SYNC_STATUS,
    bufferTrackPointOffline,
    checkStorageQuota,
    clearReferenceData,
    createIncidentOffline,
    finishPatrolOffline,
    generateUuid,
    getByKeyFromStore,
    getAllFromStore,
    getEffectivePatrolStatus,
    getOfflineObservationByUuid,
    getPatrolOfflineOverlay,
    getQueueCounts,
    getQueueSummary,
    getReferenceData,
    getSyncQueue,
    hasActiveInProgressPatrol,
    isWithinWestJava,
    listQueueRecords,
    markTracksSynced,
    recordCheckpointOffline,
    recordObservationOffline,
    saveReferenceData,
    startPatrolOffline,
    updateLocalEntityStatus,
    updateSyncQueueItem,
} from './repository';
import { createSyncApi } from './sync-engine';

const SYNCABLE_ENTITY_TYPES = new Set([
    'incident',
    'observation',
    'patrol_start',
    'patrol_finish',
    'patrol_checkpoint',
    'patrol_track',
]);

let activeSyncPromise = null;
let onlineSyncTimer = null;
let pageIsLeaving = false;
const ONLINE_SYNC_DEBOUNCE_MS = 500;

export function getRangerContext() {
    const roleMeta = document.querySelector('meta[name="fg-user-role"]');
    const userIdMeta = document.querySelector('meta[name="fg-user-id"]');
    const role = roleMeta?.getAttribute('content') || '';
    const userId = Number(userIdMeta?.getAttribute('content') || 0);

    if (!['ranger', 'citizen'].includes(role) || !Number.isInteger(userId) || userId <= 0) {
        return null;
    }

    return { userId, role };
}

function sendSwMessage(message, timeoutMs = 1500) {
    return new Promise((resolve) => {
        if (!('serviceWorker' in navigator)) {
            resolve(null);
            return;
        }

        const target = navigator.serviceWorker.controller;
        const dispatch = (worker) => {
            if (!worker) {
                resolve(null);
                return;
            }
            const channel = new MessageChannel();
            const timer = window.setTimeout(() => resolve(null), timeoutMs);
            channel.port1.onmessage = (event) => {
                window.clearTimeout(timer);
                resolve(event.data || null);
            };
            try {
                worker.postMessage(message, [channel.port2]);
            } catch {
                window.clearTimeout(timer);
                resolve(null);
            }
        };

        if (target) {
            dispatch(target);
            return;
        }

        navigator.serviceWorker.ready
            .then((reg) => dispatch(reg.active || reg.waiting || reg.installing))
            .catch(() => resolve(null));
    });
}

export function updateConnectivityBadges(isOnline = navigator.onLine) {
    document.querySelectorAll('[data-connectivity-badge]').forEach((badge) => {
        const dot = badge.querySelector('[data-connectivity-dot]');
        const text = badge.querySelector('[data-connectivity-text]');

        badge.dataset.state = isOnline ? 'online' : 'offline';

        if (isOnline) {
            badge.classList.remove('border-amber-300', 'bg-amber-100', 'text-amber-900', 'bg-amber-500/20', 'text-amber-100', 'border-amber-400/40');
            if (badge.dataset.variant === 'sidebar') {
                badge.classList.add('border-emerald-400/30', 'bg-emerald-500/20', 'text-emerald-100');
            } else {
                badge.classList.add('border-emerald-200', 'bg-emerald-50', 'text-emerald-800');
            }
            if (dot) {
                dot.className = 'inline-block h-2 w-2 rounded-full bg-emerald-500';
            }
            if (text) {
                text.textContent = 'Online';
            }
        } else {
            badge.classList.remove('border-emerald-200', 'bg-emerald-50', 'text-emerald-800', 'border-emerald-400/30', 'bg-emerald-500/20', 'text-emerald-100');
            if (badge.dataset.variant === 'sidebar') {
                badge.classList.add('border-amber-400/40', 'bg-amber-500/20', 'text-amber-100');
            } else {
                badge.classList.add('border-amber-300', 'bg-amber-100', 'text-amber-900');
            }
            if (dot) {
                dot.className = 'inline-block h-2 w-2 animate-pulse rounded-full bg-amber-500';
            }
            if (text) {
                text.textContent = 'Offline';
            }
        }
    });

    window.dispatchEvent(new CustomEvent('fg:connectivity-change', { detail: { online: isOnline } }));
}

async function refreshSummaryWidgets(userId) {
    try {
        const summary = await getQueueSummary(userId);
        window.__fgPendingSyncCount = summary.pending + summary.failed;

        document.querySelectorAll('[data-offline-pending-count]').forEach((el) => {
            el.textContent = String(summary.pending);
        });
        document.querySelectorAll('[data-offline-failed-count]').forEach((el) => {
            el.textContent = String(summary.failed);
        });
        document.querySelectorAll('[data-offline-synced-count]').forEach((el) => {
            el.textContent = String(summary.synced);
        });
        document.querySelectorAll('[data-offline-header-pending]').forEach((el) => {
            const totalPending = summary.pending + summary.failed;
            el.textContent = `${totalPending} tertunda`;
            el.hidden = totalPending === 0;
        });

        const queueListEl = document.querySelector('[data-offline-queue-preview]');
        if (queueListEl) {
            renderHomeQueuePreview(queueListEl, summary.items);
        }

        const storageEl = document.querySelector('[data-offline-storage-status]');
        if (storageEl) {
            const quota = await checkStorageQuota();
            if (!quota.supported) {
                storageEl.textContent = 'Penyimpanan lokal persisten tidak didukung pada peramban ini.';
            } else {
                const usedKb = quota.usage !== null ? `${Math.max(1, Math.round(quota.usage / 1024))} KB` : '-';
                const persistLabel = quota.persisted ? 'Dilindungi browser (persistent)' : 'Penyimpanan standar browser';
                storageEl.textContent = `${persistLabel} · Terpakai: ${usedKb}`;
            }
        }
    } catch {
        // Ignore widget update failures if IndexedDB unavailable
    }
}

function renderHomeQueuePreview(container, items) {
    const activeItems = items.filter((item) => item.status === SYNC_STATUS.PENDING || item.status === SYNC_STATUS.FAILED);
    if (activeItems.length === 0) {
        container.innerHTML = '<p class="text-xs text-slate-500">Belum ada data offline yang menunggu sinkronisasi.</p>';
        return;
    }

    const labelMap = {
        patrol_start: 'Mulai Patroli',
        patrol_finish: 'Akhiri Patroli',
        patrol_checkpoint: 'Kunjungan Checkpoint',
        observation: 'Observasi Lapangan',
        patrol_track: 'Titik Rute GPS',
        incident: 'Laporan Insiden',
        evidence: 'Bukti Foto',
    };

    container.innerHTML = activeItems.slice(-6).reverse().map((item) => {
        const isFailed = item.status === SYNC_STATUS.FAILED;
        const badgeClass = isFailed ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-800';
        const statusText = isFailed ? 'Gagal' : 'Tersimpan di perangkat (tertunda)';
        const label = labelMap[item.entity_type] || item.entity_type;
        const time = item.created_at ? new Date(item.created_at).toLocaleString('id-ID') : '';

        return `
            <div class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs">
                <div class="min-w-0">
                    <p class="font-semibold text-slate-800">${escapeHtml(label)}</p>
                    <p class="truncate font-mono text-[11px] text-slate-500">${escapeHtml(item.client_uuid)} · ${escapeHtml(time)}</p>
                </div>
                <span class="shrink-0 rounded-full px-2.5 py-0.5 font-semibold ${badgeClass}">${statusText}</span>
            </div>
        `;
    }).join('');
}

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

async function syncBootstrapAndPrecache(userId) {
    if (!navigator.onLine) {
        return null;
    }

    try {
        const response = await fetch('/ranger/offline/bootstrap', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            cache: 'no-store',
            signal: AbortSignal.timeout(15000),
        });

        if (response.status === 401 || response.status === 419 || response.redirected) {
            return null;
        }

        if (!response.ok) {
            return null;
        }

        const data = await response.json();
        if (Number(data?.user?.id) !== Number(userId)) {
            return null;
        }

        await saveReferenceData(userId, data);
        window.dispatchEvent(new Event('fg:reference-ready'));

        const currentPagePath = window.location.pathname;
        const pages = new Set(Array.isArray(data.precache_pages) ? data.precache_pages : []);
        if (currentPagePath === '/ranger' || currentPagePath.startsWith('/ranger/')) {
            pages.add(currentPagePath);
        }

        await sendSwMessage({
            type: 'SET_ACTIVE_USER',
            userId,
            precacheAssets: data.precache_assets || [],
            precachePages: Array.from(pages),
        }, 5000);

        return data;
    } catch {
        return null;
    }
}

function sleep(milliseconds) {
    return new Promise((resolve) => window.setTimeout(resolve, milliseconds));
}

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

async function waitForServerSync(recordId) {
    for (let attempt = 0; attempt < 30; attempt += 1) {
        const response = await fetch(`/sync/${recordId}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            cache: 'no-store',
        });

        if (!response.ok) {
            throw new Error('Status sinkronisasi server tidak dapat dibaca.');
        }

        const record = await response.json();
        if (record.status === SYNC_STATUS.SYNCED || record.status === SYNC_STATUS.FAILED) {
            return record;
        }

        await sleep(500);
    }

    return null;
}

async function uploadOfflineEvidence(userId, item, entityId) {
    const evidenceUuid = item.payload?.evidence_client_uuid;
    if (!evidenceUuid || !entityId || !['incident', 'observation'].includes(item.entity_type)) {
        return;
    }

    const evidence = await getByKeyFromStore(userId, OFFLINE_STORES.EVIDENCES, evidenceUuid);
    if (!evidence?.blob) {
        return;
    }

    const formData = new FormData();
    formData.append('photo', evidence.blob, evidence.file_name || `${evidenceUuid}.jpg`);
    formData.append('parent_type', item.entity_type);
    formData.append('parent_id', String(entityId));
    formData.append('client_uuid', evidence.client_uuid);
    if (evidence.latitude !== null && evidence.latitude !== undefined) {
        formData.append('latitude', String(evidence.latitude));
    }
    if (evidence.longitude !== null && evidence.longitude !== undefined) {
        formData.append('longitude', String(evidence.longitude));
    }

    const response = await fetch('/sync/evidence', {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
        },
        credentials: 'same-origin',
        body: formData,
    });

    if (!response.ok) {
        const body = await response.json().catch(() => ({}));
        throw new Error(body.message || 'Bukti foto offline gagal disinkronkan.');
    }

    const result = await response.json();
    await updateLocalEntityStatus(userId, OFFLINE_STORES.EVIDENCES, evidenceUuid, {
        sync_status: SYNC_STATUS.SYNCED,
        synced_at: new Date().toISOString(),
        server_id: result.evidence?.id || null,
        error_message: null,
    });
}

async function markLocalEntitySynced(userId, item, remote) {
    const storeByType = {
        incident: OFFLINE_STORES.INCIDENTS,
        observation: OFFLINE_STORES.OBSERVATIONS,
        patrol_start: OFFLINE_STORES.PATROLS,
        patrol_finish: OFFLINE_STORES.PATROLS,
        patrol_checkpoint: OFFLINE_STORES.PATROL_CHECKPOINTS,
        patrol_track: OFFLINE_STORES.PATROL_TRACKS,
    };
    const storeName = storeByType[item.entity_type];

    if (!storeName) {
        return;
    }

    await updateLocalEntityStatus(userId, storeName, item.client_uuid, {
        sync_status: remote.status,
        synced_at: remote.synced_at,
        server_id: remote.entity_id,
        error_message: remote.error_message,
    });
}

async function flushSyncQueue(userId) {
    if (!navigator.onLine) {
        return { synced: 0, failed: 0, pending: 0 };
    }

    if (activeSyncPromise) {
        return activeSyncPromise;
    }

    activeSyncPromise = (async () => {
        const items = (await getSyncQueue(userId))
            .filter((item) => [SYNC_STATUS.PENDING, SYNC_STATUS.FAILED].includes(item.status))
            .filter((item) => SYNCABLE_ENTITY_TYPES.has(item.entity_type))
            .sort((a, b) => String(a.created_at).localeCompare(String(b.created_at)));
        const result = { synced: 0, failed: 0, pending: 0 };

        for (const item of items) {
            try {
                const response = await fetch('/sync', {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        client_uuid: item.client_uuid,
                        entity_type: item.entity_type,
                        payload: item.payload || {},
                    }),
                });

                if (!response.ok) {
                    const body = await response.json().catch(() => ({}));
                    throw new Error(body.message || 'Data offline ditolak oleh server.');
                }

                const body = await response.json();
                const remote = await waitForServerSync(body.record?.id);
                if (!remote) {
                    await updateSyncQueueItem(userId, item.client_uuid, {
                        status: SYNC_STATUS.PENDING,
                        last_attempt_at: new Date().toISOString(),
                    });
                    result.pending += 1;
                    continue;
                }

                await updateSyncQueueItem(userId, item.client_uuid, {
                    status: remote.status,
                    entity_id: remote.entity_id,
                    attempts: remote.attempts,
                    last_attempt_at: remote.last_attempt_at,
                    synced_at: remote.synced_at,
                    error_message: remote.error_message,
                });

                await markLocalEntitySynced(userId, item, remote);

                if (remote.status === SYNC_STATUS.SYNCED) {
                    await uploadOfflineEvidence(userId, item, remote.entity_id);
                    result.synced += 1;
                } else {
                    result.failed += 1;
                }
            } catch (error) {
                await updateSyncQueueItem(userId, item.client_uuid, {
                    status: SYNC_STATUS.PENDING,
                    last_attempt_at: new Date().toISOString(),
                    error_message: error?.message || 'Sinkronisasi akan dicoba kembali.',
                });
                result.pending += 1;
            }
        }

        window.dispatchEvent(new CustomEvent('fg:offline-queue-updated'));
        return result;
    })().finally(() => {
        activeSyncPromise = null;
    });

    return activeSyncPromise;
}

function attachLogoutGuard(userId) {
    document.querySelectorAll('form[action$="/logout"]').forEach((form) => {
        if (form.dataset.offlineLogoutBound === 'true') {
            return;
        }
        form.dataset.offlineLogoutBound = 'true';

        form.addEventListener('submit', async (event) => {
            if (form.dataset.offlineLogoutConfirmed === 'true') {
                return;
            }

            event.preventDefault();

            let summary = { pending: window.__fgPendingSyncCount || 0, failed: 0 };
            try {
                summary = await getQueueSummary(userId);
            } catch {
                // Allow logout cleanly
            }

            const unsyncedCount = (summary.pending || 0) + (summary.failed || 0);
            if (unsyncedCount > 0) {
                const warningMessage = `Masih ada ${unsyncedCount} data tertunda atau gagal disinkronkan (${summary.pending} tertunda, ${summary.failed} gagal) yang belum terkirim ke server. Data tetap tersimpan aman di perangkat. Tetap keluar dari akun?`;
                const confirmed = await askLogoutConfirmation(warningMessage);
                if (!confirmed) {
                    return;
                }
            }

            await Promise.race([
                Promise.all([
                    clearReferenceData(userId).catch(() => null),
                    sendSwMessage({ type: 'LOGOUT_CLEANUP' }, 400),
                ]),
                new Promise((resolve) => window.setTimeout(resolve, 450)),
            ]);

            form.dataset.offlineLogoutConfirmed = 'true';
            form.submit();
        });
    });
}

function askLogoutConfirmation(messageText) {
    const modal = document.querySelector('#crud-confirmation');
    const messageEl = document.querySelector('#crud-confirmation-message');
    const cancelBtn = document.querySelector('[data-confirm-cancel]');
    const proceedBtn = document.querySelector('[data-confirm-continue]');

    if (!modal?.showModal || !messageEl || !cancelBtn || !proceedBtn) {
        return Promise.resolve(window.confirm(messageText));
    }

    return new Promise((resolve) => {
        messageEl.textContent = messageText;
        const cleanup = (answer) => {
            cancelBtn.removeEventListener('click', onCancel);
            proceedBtn.removeEventListener('click', onProceed);
            modal.removeEventListener('close', onCancel);
            modal.classList.remove('flex');
            if (modal.open) modal.close();
            resolve(answer);
        };

        const onCancel = () => cleanup(false);
        const onProceed = () => cleanup(true);

        cancelBtn.addEventListener('click', onCancel, { once: true });
        proceedBtn.addEventListener('click', onProceed, { once: true });
        modal.addEventListener('close', onCancel, { once: true });
        modal.showModal();
        modal.classList.add('flex');
        cancelBtn.focus();
    });
}

export async function initRangerOfflineSupport() {
    const ctx = getRangerContext();
    if (!ctx) {
        return;
    }

    const { userId, role } = ctx;
    setStorageRole(role);
    const syncApi = createSyncApi(userId, role);
    window.ForestGuardSync = syncApi;

    window.ForestGuardOffline = {
        userId,
        STORES: OFFLINE_STORES,
        SYNC_STATUS,
        getDatabaseName: (id = userId) => getDatabaseName(id),
        openDatabase: (id = userId) => openDatabase(id),
        generateUuid,
        isWithinWestJava,
        validatePhotoFile,
        validateAndCompressPhoto,
        getAllFromStore: (storeName, id = userId) => getAllFromStore(id, storeName),
        getSyncQueue: (status = null, id = userId) => getSyncQueue(id, status),
        updateSyncQueueItem: (clientUuid, updates, id = userId) => updateSyncQueueItem(id, clientUuid, updates),
        updateLocalEntityStatus: (storeName, clientUuid, updates, id = userId) => updateLocalEntityStatus(id, storeName, clientUuid, updates),
        flushSyncQueue: () => flushSyncQueue(userId),
        getQueueSummary: (id = userId) => getQueueSummary(id),
        getCounts: (id = userId) => getQueueCounts(id),
        listRecords: (filter = {}, id = userId) => listQueueRecords(id, filter),
        syncNow: () => syncApi.syncNow(),
        retryRecord: (clientUuid) => syncApi.retryRecord(clientUuid),
        retryAllFailed: () => syncApi.retryAllFailed(),
        getReferenceData: (id = userId) => getReferenceData(id),
        saveReferenceData: (data, id = userId) => saveReferenceData(id, data),
        clearReferenceData: (id = userId) => clearReferenceData(id),
        hasActiveInProgressPatrol: (excludeId = null, id = userId) => hasActiveInProgressPatrol(id, excludeId),
        getEffectivePatrolStatus: (patrolId, serverStatus, id = userId) => getEffectivePatrolStatus(id, patrolId, serverStatus),
        getPatrolOfflineOverlay: (patrolId, id = userId) => getPatrolOfflineOverlay(id, patrolId),
        getOfflineObservationByUuid: (uuid, id = userId) => getOfflineObservationByUuid(id, uuid),
        startPatrolOffline: (params, id = userId) => startPatrolOffline(id, params),
        finishPatrolOffline: (params, id = userId) => finishPatrolOffline(id, params),
        recordCheckpointOffline: (params, id = userId) => recordCheckpointOffline(id, params),
        recordObservationOffline: (params, id = userId) => recordObservationOffline(id, params),
        bufferTrackPointOffline: (params, id = userId) => bufferTrackPointOffline(id, params),
        markTracksSynced: (uuids, id = userId) => markTracksSynced(id, uuids),
        createIncidentOffline: (params, id = userId) => createIncidentOffline(id, params),
        checkStorageQuota,
        refreshWidgets: () => refreshSummaryWidgets(userId),
        refreshBootstrap: () => syncBootstrapAndPrecache(userId),
        logoutCleanup: async () => {
            await clearReferenceData(userId);
            await sendSwMessage({ type: 'LOGOUT_CLEANUP' }, 500);
        },
        isOnline: () => navigator.onLine,
        escapeHtml,
    };

    window.addEventListener('fg:offline-queue-updated', () => {
        refreshSummaryWidgets(userId);
    });

    const incidentSupportReady = initRangerIncidentOfflineSupport();

    const renderConnectivity = () => updateConnectivityBadges(navigator.onLine);
    window.addEventListener('online', renderConnectivity);
    window.addEventListener('offline', renderConnectivity);
    renderConnectivity();
    attachLogoutGuard(userId);

    await openDatabase(userId).then((db) => db.close()).catch(() => null);

    if (navigator.onLine) {
        const counts = await syncApi.getCounts().catch(() => ({ pending: 0 }));
        if (counts.pending > 0) {
            await syncApi.syncNow().catch(() => null);
            await refreshSummaryWidgets(userId);
        }
    }

    if ('serviceWorker' in navigator) {
        try {
            await navigator.serviceWorker.register('/sw.js', { scope: '/' });
            if (role === 'citizen') {
                await sendSwMessage({
                    type: 'SET_ACTIVE_USER',
                    userId,
                    precachePages: ['/citizen/laporan', '/citizen/laporan/buat'],
                }, 5000);
            }
        } catch {
            // SW registration may fail in insecure non-localhost origins
        }
    }

    if (role === 'ranger') {
        await hydratePatrolShowFromOffline();
        await hydratePatrolIndexFromOffline();
    }
    await incidentSupportReady;
    await refreshSummaryWidgets(userId);
    window.dispatchEvent(new CustomEvent('fg:offline-ready', { detail: { userId } }));

    if (navigator.onLine) {
        if (role === 'ranger') {
            await syncBootstrapAndPrecache(userId);
            await flushSyncQueue(userId);
        }
        await refreshSummaryWidgets(userId);
    }

    window.addEventListener('online', async () => {
        window.clearTimeout(onlineSyncTimer);
        onlineSyncTimer = window.setTimeout(async () => {
            onlineSyncTimer = null;
            const counts = await syncApi.getCounts().catch(() => ({ pending: 0 }));
            if (pageIsLeaving) {
                return;
            }
            if (counts.pending > 0) {
                await syncApi.syncNow().catch(() => null);
            }
            if (pageIsLeaving) {
                return;
            }
            if (role !== 'ranger') {
                await refreshSummaryWidgets(userId);
                return;
            }
            await syncBootstrapAndPrecache(userId);
            if (pageIsLeaving) {
                return;
            }
            await flushSyncQueue(userId);
            await refreshSummaryWidgets(userId);
        }, ONLINE_SYNC_DEBOUNCE_MS);
    });

    window.addEventListener('pagehide', () => {
        pageIsLeaving = true;
        window.clearTimeout(onlineSyncTimer);
        onlineSyncTimer = null;
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            pageIsLeaving = false;
        }
    });
}

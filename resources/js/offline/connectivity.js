import { OFFLINE_STORES, getDatabaseName, openDatabase } from './db';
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
} from './repository';
import { createSyncApi } from './sync-engine';

export function getRangerContext() {
    const roleMeta = document.querySelector('meta[name="fg-user-role"]');
    const userIdMeta = document.querySelector('meta[name="fg-user-id"]');
    const role = roleMeta?.getAttribute('content') || '';
    const userId = Number(userIdMeta?.getAttribute('content') || 0);

    if (role !== 'ranger' || !Number.isInteger(userId) || userId <= 0) {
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

            let summary = { pending: 0, failed: 0 };
            try {
                summary = await Promise.race([
                    getQueueSummary(userId),
                    new Promise((resolve) => window.setTimeout(() => resolve({ pending: window.__fgPendingSyncCount || 0, failed: 0 }), 350)),
                ]);
            } catch {
                // Allow logout cleanly
            }

            const unsyncedCount = (summary.pending || 0) + (summary.failed || 0);
            if (unsyncedCount > 0) {
                const warningMessage = `Masih ada ${summary.pending} data tertunda dan ${summary.failed} data gagal sinkronisasi yang belum terkirim ke server. Data tertunda Anda akan tetap tersimpan aman di perangkat. Tetap keluar dari akun?`;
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

    if (!modal || !messageEl || !cancelBtn || !proceedBtn) {
        return Promise.resolve(window.confirm(messageText));
    }

    return new Promise((resolve) => {
        messageEl.textContent = messageText;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        proceedBtn.focus();

        const cleanup = (answer) => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            cancelBtn.removeEventListener('click', onCancel);
            proceedBtn.removeEventListener('click', onProceed);
            resolve(answer);
        };

        const onCancel = () => cleanup(false);
        const onProceed = () => cleanup(true);

        cancelBtn.addEventListener('click', onCancel, { once: true });
        proceedBtn.addEventListener('click', onProceed, { once: true });
    });
}

export async function initRangerOfflineSupport() {
    const ctx = getRangerContext();
    if (!ctx) {
        return;
    }

    const { userId } = ctx;
    const syncApi = createSyncApi(userId);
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

    updateConnectivityBadges(navigator.onLine);
    attachLogoutGuard(userId);

    if ('serviceWorker' in navigator) {
        try {
            await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        } catch {
            // SW registration may fail in insecure non-localhost origins
        }
    }

    await openDatabase(userId).then((db) => db.close()).catch(() => null);
    await hydratePatrolShowFromOffline();
    await hydratePatrolIndexFromOffline();
    await initRangerIncidentOfflineSupport();
    await refreshSummaryWidgets(userId);
    window.dispatchEvent(new CustomEvent('fg:offline-ready', { detail: { userId } }));

    if (navigator.onLine) {
        const counts = await syncApi.getCounts().catch(() => ({ pending: 0 }));
        if (counts.pending > 0) {
            await syncApi.syncNow().catch(() => null);
        }
        await syncBootstrapAndPrecache(userId);
    }

    window.addEventListener('online', async () => {
        updateConnectivityBadges(true);
        const counts = await syncApi.getCounts().catch(() => ({ pending: 0 }));
        if (counts.pending > 0) {
            await syncApi.syncNow().catch(() => null);
        }
        await syncBootstrapAndPrecache(userId);
        await refreshSummaryWidgets(userId);
    });

    window.addEventListener('offline', () => {
        updateConnectivityBadges(false);
    });

    window.addEventListener('fg:offline-queue-updated', () => {
        refreshSummaryWidgets(userId);
    });
}

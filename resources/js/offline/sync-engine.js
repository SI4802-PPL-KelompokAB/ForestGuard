import {
    SYNC_STATUS,
    applyQueueSyncOutcome,
    getEvidenceByUuid,
    getQueueCounts,
    getSyncQueue,
    listQueueRecords,
    retryAllFailedRecords,
    retryQueueRecord,
} from './repository';

export const SYNC_CONFIG = {
    ENDPOINT: '/ranger/sync',
    REQUEST_TIMEOUT_MS: 20000,
    MAX_TRANSIENT_ATTEMPTS: 5,
    MAX_DEFER_PASSES: 3,
    ENTITY_ORDER: [
        'patrol',
        'patrol_start',
        'patrol_checkpoint',
        'observation',
        'patrol_track',
        'incident',
        'evidence',
        'patrol_finish',
    ],
};

let inMemoryLock = Promise.resolve();
let pageSyncAbortController = new AbortController();

if (typeof window !== 'undefined') {
    window.addEventListener('pagehide', () => pageSyncAbortController.abort());
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            pageSyncAbortController = new AbortController();
        }
    });
}

function dispatchEvent(name, detail = {}) {
    window.dispatchEvent(new CustomEvent(name, { detail }));
}

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || document.querySelector('input[name="_token"]')?.value
        || '';
}

function entityPriority(entityType) {
    const idx = SYNC_CONFIG.ENTITY_ORDER.indexOf(entityType);
    return idx === -1 ? SYNC_CONFIG.ENTITY_ORDER.length : idx;
}

function sortByDependencyOrder(items) {
    return [...items].sort((a, b) => {
        const orderDiff = entityPriority(a.entity_type) - entityPriority(b.entity_type);
        if (orderDiff !== 0) {
            return orderDiff;
        }
        return String(a.created_at || '').localeCompare(String(b.created_at || ''));
    });
}

function hasFailedParent(item, failedUuidSet) {
    const payload = item.payload || {};
    const parentCandidates = [
        payload.patrol_client_uuid,
        payload.source_observation_uuid,
        payload.parent_uuid,
    ].filter(Boolean);

    return parentCandidates.some((uuid) => failedUuidSet.has(uuid));
}

async function withSyncLock(userId, callback, pageAbortSignal) {
    const lockName = `fg-sync-u${userId}`;
    if (typeof navigator !== 'undefined' && navigator.locks && typeof navigator.locks.request === 'function') {
        return await navigator.locks.request(
            lockName,
            { signal: pageAbortSignal },
            async () => await callback(),
        );
    }

    const previousLock = inMemoryLock;
    let releaseLock;
    inMemoryLock = new Promise((resolve) => {
        releaseLock = resolve;
    });

    await previousLock;
    try {
        return await callback();
    } finally {
        releaseLock();
    }
}

async function sendSingleRecord(userId, item, pageAbortSignal, endpoint) {
    const formData = new FormData();
    formData.append('entity_type', item.entity_type);
    formData.append('client_uuid', item.client_uuid);
    formData.append('payload', JSON.stringify(item.payload || {}));

    const evidenceUuid = item.entity_type === 'evidence'
        ? item.entity_uuid
        : (item.payload?.evidence_client_uuid || null);

    if (evidenceUuid) {
        const evidence = await getEvidenceByUuid(userId, evidenceUuid);
        if (evidence?.blob instanceof Blob) {
            const filename = evidence.file_name || (evidence.mime_type === 'image/png' ? 'foto.png' : 'foto.jpg');
            formData.append('photo', evidence.blob, filename);
        }
    }

    const headers = {
        Accept: 'application/json',
    };
    const csrfToken = getCsrfToken();
    if (csrfToken) {
        headers['X-CSRF-TOKEN'] = csrfToken;
    }

    const requestController = new AbortController();
    const timeoutId = window.setTimeout(
        () => requestController.abort(new DOMException('Sync request timed out.', 'TimeoutError')),
        SYNC_CONFIG.REQUEST_TIMEOUT_MS,
    );
    const abortOnPageHide = () => requestController.abort();
    if (pageAbortSignal.aborted) {
        abortOnPageHide();
    } else {
        pageAbortSignal.addEventListener('abort', abortOnPageHide, { once: true });
    }

    let response;
    let body = null;
    try {
        response = await fetch(endpoint, {
            method: 'POST',
            body: formData,
            headers,
            credentials: 'same-origin',
            signal: requestController.signal,
        });
        try {
            body = await response.json();
        } catch {
            body = null;
        }
    } finally {
        window.clearTimeout(timeoutId);
        pageAbortSignal.removeEventListener('abort', abortOnPageHide);
    }

    return { response, body };
}

export async function runSync(userId, role = 'ranger') {
    const pageAbortSignal = pageSyncAbortController.signal;
    if (!navigator.onLine) {
        return {
            skipped: true,
            reason: 'offline',
            processed: 0,
            synced: 0,
            duplicate: 0,
            failed: 0,
            deferred: 0,
            pausedForAuth: false,
        };
    }

    const endpoint = role === 'citizen' ? '/citizen/sync' : SYNC_CONFIG.ENDPOINT;

    return await withSyncLock(userId, async () => {
        const allPending = sortByDependencyOrder(await getSyncQueue(userId, SYNC_STATUS.PENDING));
        const totalInitial = allPending.length;

        const summary = {
            skipped: false,
            processed: 0,
            synced: 0,
            duplicate: 0,
            failed: 0,
            deferred: 0,
            pausedForAuth: false,
        };

        if (totalInitial === 0) {
            return summary;
        }

        dispatchEvent('fg:sync-start', { total: totalInitial });

        const allExisting = await getSyncQueue(userId);
        const failedUuids = new Set(
            allExisting.filter((i) => i.status === SYNC_STATUS.FAILED).map((i) => i.client_uuid),
        );

        let queueToProcess = allPending;
        let pass = 0;

        while (queueToProcess.length > 0 && pass < SYNC_CONFIG.MAX_DEFER_PASSES) {
            pass += 1;
            const deferredNext = [];
            let madeProgress = false;

            for (const item of queueToProcess) {
                if (pageAbortSignal.aborted) {
                    deferredNext.push(item);
                    break;
                }

                if (!navigator.onLine) {
                    deferredNext.push(item);
                    break;
                }

                if (hasFailedParent(item, failedUuids)) {
                    const msg = 'Data induk gagal disinkronkan. Perbaiki dan coba ulang data induk terlebih dahulu.';
                    await applyQueueSyncOutcome(userId, item.client_uuid, {
                        status: SYNC_STATUS.FAILED,
                        apiStatus: 'failed',
                        httpStatus: 409,
                        message: msg,
                    });
                    failedUuids.add(item.client_uuid);
                    summary.failed += 1;
                    summary.processed += 1;
                    madeProgress = true;
                    dispatchEvent('fg:sync-error', {
                        client_uuid: item.client_uuid,
                        entity_type: item.entity_type,
                        message: msg,
                        retryable: true,
                    });
                    dispatchEvent('fg:sync-progress', {
                        current: summary.processed,
                        total: totalInitial,
                        client_uuid: item.client_uuid,
                        entity_type: item.entity_type,
                        status: 'failed',
                        message: msg,
                    });
                    continue;
                }

                try {
                    const { response, body } = await sendSingleRecord(userId, item, pageAbortSignal, endpoint);
                    const httpStatus = response.status;

                    if (httpStatus === 401 || httpStatus === 419) {
                        const authMsg = 'Sesi atau token keamanan kedaluwarsa. Silakan masuk kembali untuk melanjutkan sinkronisasi.';
                        summary.pausedForAuth = true;
                        dispatchEvent('fg:sync-auth-required', { statusCode: httpStatus, message: authMsg });
                        break;
                    }

                    if (response.ok && (body?.status === 'synced' || body?.status === 'duplicate')) {
                        await applyQueueSyncOutcome(userId, item.client_uuid, {
                            status: SYNC_STATUS.SYNCED,
                            apiStatus: body.status,
                            httpStatus,
                            serverId: body.server_id ?? null,
                            message: body.message || 'Berhasil disinkronkan.',
                        });
                        if (body.status === 'duplicate') {
                            summary.duplicate += 1;
                        } else {
                            summary.synced += 1;
                        }
                        summary.processed += 1;
                        madeProgress = true;
                        dispatchEvent('fg:sync-progress', {
                            current: summary.processed,
                            total: totalInitial,
                            client_uuid: item.client_uuid,
                            entity_type: item.entity_type,
                            status: body.status,
                            server_id: body.server_id ?? null,
                            message: body.message,
                        });
                        continue;
                    }

                    if (body?.status === 'parent_missing') {
                        deferredNext.push(item);
                        dispatchEvent('fg:sync-progress', {
                            current: summary.processed,
                            total: totalInitial,
                            client_uuid: item.client_uuid,
                            entity_type: item.entity_type,
                            status: 'parent_missing',
                            message: body.message,
                        });
                        continue;
                    }

                    // Permanent errors (422, 403, 409 non-parent_missing)
                    if (httpStatus === 422 || httpStatus === 403 || httpStatus === 409) {
                        const errMsg = body?.message || 'Data ditolak oleh server.';
                        await applyQueueSyncOutcome(userId, item.client_uuid, {
                            status: SYNC_STATUS.FAILED,
                            apiStatus: 'failed',
                            httpStatus,
                            message: errMsg,
                        });
                        failedUuids.add(item.client_uuid);
                        summary.failed += 1;
                        summary.processed += 1;
                        madeProgress = true;
                        dispatchEvent('fg:sync-error', {
                            client_uuid: item.client_uuid,
                            entity_type: item.entity_type,
                            message: errMsg,
                            retryable: false,
                        });
                        dispatchEvent('fg:sync-progress', {
                            current: summary.processed,
                            total: totalInitial,
                            client_uuid: item.client_uuid,
                            entity_type: item.entity_type,
                            status: 'failed',
                            message: errMsg,
                        });
                        continue;
                    }

                    // 5xx or unexpected transient server error
                    const nextAttempts = (item.attempts || 0) + 1;
                    const reachedMax = nextAttempts >= SYNC_CONFIG.MAX_TRANSIENT_ATTEMPTS;
                    const errMsg = body?.message || `Server bermasalah (HTTP ${httpStatus}).`;
                    await applyQueueSyncOutcome(userId, item.client_uuid, {
                        status: reachedMax ? SYNC_STATUS.FAILED : SYNC_STATUS.PENDING,
                        apiStatus: reachedMax ? 'failed' : 'pending_retry',
                        httpStatus,
                        message: errMsg,
                    });
                    if (reachedMax) {
                        failedUuids.add(item.client_uuid);
                        summary.failed += 1;
                        summary.processed += 1;
                    } else {
                        summary.deferred += 1;
                    }
                    dispatchEvent('fg:sync-error', {
                        client_uuid: item.client_uuid,
                        entity_type: item.entity_type,
                        message: errMsg,
                        retryable: true,
                    });
                } catch (error) {
                    if (pageAbortSignal.aborted) {
                        deferredNext.push(item);
                        break;
                    }

                    const nextAttempts = (item.attempts || 0) + 1;
                    const reachedMax = nextAttempts >= SYNC_CONFIG.MAX_TRANSIENT_ATTEMPTS;
                    const errMsg = error?.name === 'TimeoutError'
                        ? 'Waktu permintaan habis (timeout). Akan dicoba ulang.'
                        : 'Koneksi jaringan terputus saat mengirim data. Akan dicoba ulang.';

                    await applyQueueSyncOutcome(userId, item.client_uuid, {
                        status: reachedMax ? SYNC_STATUS.FAILED : SYNC_STATUS.PENDING,
                        apiStatus: reachedMax ? 'failed' : 'network_error',
                        httpStatus: null,
                        message: errMsg,
                    });
                    if (reachedMax) {
                        failedUuids.add(item.client_uuid);
                        summary.failed += 1;
                        summary.processed += 1;
                    } else {
                        summary.deferred += 1;
                    }
                    dispatchEvent('fg:sync-error', {
                        client_uuid: item.client_uuid,
                        entity_type: item.entity_type,
                        message: errMsg,
                        retryable: true,
                    });
                }
            }

            if (pageAbortSignal.aborted || summary.pausedForAuth || !madeProgress) {
                if (!pageAbortSignal.aborted
                    && !summary.pausedForAuth
                    && deferredNext.length > 0
                    && pass >= SYNC_CONFIG.MAX_DEFER_PASSES) {
                    summary.deferred += deferredNext.length;
                }
                break;
            }

            queueToProcess = sortByDependencyOrder(deferredNext);
        }

        dispatchEvent('fg:offline-queue-updated');
        dispatchEvent('fg:sync-complete', summary);

        return summary;
    }, pageAbortSignal);
}

export function createSyncApi(userId, role = 'ranger') {
    return {
        config: SYNC_CONFIG,
        syncNow: () => runSync(userId, role),
        retryRecord: async (clientUuid) => {
            const updated = await retryQueueRecord(userId, clientUuid);
            dispatchEvent('fg:offline-queue-updated');
            return updated;
        },
        retryAllFailed: async () => {
            const result = await retryAllFailedRecords(userId);
            dispatchEvent('fg:offline-queue-updated');
            return result;
        },
        getCounts: () => getQueueCounts(userId),
        listRecords: (filter = {}) => listQueueRecords(userId, filter),
    };
}

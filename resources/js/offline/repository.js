import {
    OFFLINE_STORES,
    openDatabase,
    requestToPromise,
    transactionToPromise,
} from './db';

export const SYNC_STATUS = {
    PENDING: 'pending',
    SYNCED: 'synced',
    FAILED: 'failed',
};

export const OBSERVATION_CATEGORIES = [
    'Kondisi hutan',
    'Aktivitas mencurigakan',
    'Temuan satwa',
];

const WEST_JAVA_BOUNDS = {
    minLat: -7.90,
    maxLat: -5.90,
    minLng: 106.35,
    maxLng: 108.85,
};

export function generateUuid() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    const bytes = new Uint8Array(16);
    if (typeof crypto !== 'undefined' && typeof crypto.getRandomValues === 'function') {
        crypto.getRandomValues(bytes);
    } else {
        for (let i = 0; i < 16; i += 1) {
            bytes[i] = Math.floor(Math.random() * 256);
        }
    }

    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

export function isWithinWestJava(latitude, longitude) {
    const lat = Number(latitude);
    const lng = Number(longitude);
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
        return false;
    }

    return lat >= WEST_JAVA_BOUNDS.minLat
        && lat <= WEST_JAVA_BOUNDS.maxLat
        && lng >= WEST_JAVA_BOUNDS.minLng
        && lng <= WEST_JAVA_BOUNDS.maxLng;
}

function buildQueueRecord({ userId, entityType, clientUuid, entityUuid, payload }) {
    return {
        user_id: Number(userId),
        entity_type: entityType,
        client_uuid: clientUuid,
        entity_uuid: entityUuid || clientUuid,
        server_id: null,
        payload,
        status: SYNC_STATUS.PENDING,
        attempts: 0,
        attempt_history: [],
        created_at: new Date().toISOString(),
        last_attempt_at: null,
        synced_at: null,
        error_message: null,
    };
}

export async function getAllFromStore(userId, storeName) {
    const db = await openDatabase(userId);
    try {
        const tx = db.transaction([storeName], 'readonly');
        return await requestToPromise(tx.objectStore(storeName).getAll());
    } finally {
        db.close();
    }
}

export async function getByKey(userId, storeName, key) {
    const db = await openDatabase(userId);
    try {
        const tx = db.transaction([storeName], 'readonly');
        return await requestToPromise(tx.objectStore(storeName).get(key));
    } finally {
        db.close();
    }
}

export async function saveReferenceData(userId, bootstrapData) {
    const db = await openDatabase(userId);
    try {
        const tx = db.transaction([OFFLINE_STORES.REFERENCE_CACHE], 'readwrite');
        const store = tx.objectStore(OFFLINE_STORES.REFERENCE_CACHE);
        store.put({ key: 'patrols', data: bootstrapData.patrols || [], updated_at: bootstrapData.generated_at });
        store.put({ key: 'incident_types', data: bootstrapData.incident_types || [], updated_at: bootstrapData.generated_at });
        store.put({ key: 'forest_areas', data: bootstrapData.forest_areas || [], updated_at: bootstrapData.generated_at });
        store.put({ key: 'assigned_cases', data: bootstrapData.assigned_cases || [], updated_at: bootstrapData.generated_at });
        store.put({
            key: 'meta',
            data: {
                user_id: Number(userId),
                generated_at: bootstrapData.generated_at,
                precache_pages: bootstrapData.precache_pages || [],
            },
            updated_at: bootstrapData.generated_at,
        });
        await transactionToPromise(tx);
    } finally {
        db.close();
    }
}

export async function getReferenceData(userId) {
    const rows = await getAllFromStore(userId, OFFLINE_STORES.REFERENCE_CACHE);
    const map = {};
    for (const row of rows) {
        map[row.key] = row.data;
    }

    return {
        patrols: map.patrols || [],
        incident_types: map.incident_types || [],
        forest_areas: map.forest_areas || [],
        assigned_cases: map.assigned_cases || [],
        meta: map.meta || null,
    };
}

export async function clearReferenceData(userId) {
    const db = await openDatabase(userId);
    try {
        const tx = db.transaction([OFFLINE_STORES.REFERENCE_CACHE], 'readwrite');
        tx.objectStore(OFFLINE_STORES.REFERENCE_CACHE).clear();
        await transactionToPromise(tx);
    } finally {
        db.close();
    }
}

export async function getSyncQueue(userId, statusFilter = null) {
    const items = await getAllFromStore(userId, OFFLINE_STORES.SYNC_QUEUE);
    const sorted = items.sort((a, b) => String(a.created_at).localeCompare(String(b.created_at)));
    if (!statusFilter) {
        return sorted;
    }

    return sorted.filter((item) => item.status === statusFilter);
}

export async function getQueueSummary(userId) {
    const items = await getSyncQueue(userId);
    let pending = 0;
    let synced = 0;
    let failed = 0;

    for (const item of items) {
        if (item.status === SYNC_STATUS.PENDING) pending += 1;
        else if (item.status === SYNC_STATUS.SYNCED) synced += 1;
        else if (item.status === SYNC_STATUS.FAILED) failed += 1;
    }

    return {
        pending,
        synced,
        failed,
        total: items.length,
        items,
    };
}

export async function getQueueCounts(userId) {
    const summary = await getQueueSummary(userId);
    return {
        pending: summary.pending,
        synced: summary.synced,
        failed: summary.failed,
        total: summary.total,
    };
}

export async function listQueueRecords(userId, filter = {}) {
    const items = await getSyncQueue(userId, filter?.status || null);
    if (!filter?.entity_type) {
        return items;
    }

    return items.filter((item) => item.entity_type === filter.entity_type);
}

export async function getEvidenceByUuid(userId, evidenceUuid) {
    if (!evidenceUuid) return null;
    return await getByKey(userId, OFFLINE_STORES.EVIDENCES, evidenceUuid);
}

const ENTITY_STORE_BY_TYPE = {
    patrol: OFFLINE_STORES.PATROLS,
    patrol_start: OFFLINE_STORES.PATROLS,
    patrol_finish: OFFLINE_STORES.PATROLS,
    patrol_checkpoint: OFFLINE_STORES.PATROL_CHECKPOINTS,
    observation: OFFLINE_STORES.OBSERVATIONS,
    patrol_track: OFFLINE_STORES.PATROL_TRACKS,
    incident: OFFLINE_STORES.INCIDENTS,
    evidence: OFFLINE_STORES.EVIDENCES,
};

export async function applyQueueSyncOutcome(userId, clientUuid, outcome) {
    const nowIso = new Date().toISOString();
    const db = await openDatabase(userId);
    try {
        const preTx = db.transaction([OFFLINE_STORES.SYNC_QUEUE], 'readonly');
        const current = await requestToPromise(preTx.objectStore(OFFLINE_STORES.SYNC_QUEUE).get(clientUuid));
        if (!current) {
            return null;
        }

        const entityStoreName = ENTITY_STORE_BY_TYPE[current.entity_type];
        const evidenceUuid = current.entity_type === 'evidence'
            ? current.entity_uuid
            : (current.payload?.evidence_client_uuid || null);

        const storeNames = new Set([OFFLINE_STORES.SYNC_QUEUE]);
        if (entityStoreName) storeNames.add(entityStoreName);
        if (evidenceUuid) storeNames.add(OFFLINE_STORES.EVIDENCES);

        const tx = db.transaction(Array.from(storeNames), 'readwrite');
        const queueStore = tx.objectStore(OFFLINE_STORES.SYNC_QUEUE);
        const queueItem = await requestToPromise(queueStore.get(clientUuid));
        if (!queueItem) {
            await transactionToPromise(tx);
            return null;
        }

        const history = Array.isArray(queueItem.attempt_history) ? queueItem.attempt_history : [];
        const nextAttempts = (queueItem.attempts || 0) + (outcome.incrementAttempt === false ? 0 : 1);

        queueItem.status = outcome.status;
        queueItem.attempts = nextAttempts;
        queueItem.last_attempt_at = nowIso;
        queueItem.error_message = outcome.status === SYNC_STATUS.SYNCED ? null : (outcome.message || null);

        if (outcome.status === SYNC_STATUS.SYNCED) {
            queueItem.synced_at = queueItem.synced_at || nowIso;
            if (outcome.serverId !== undefined && outcome.serverId !== null) {
                queueItem.server_id = outcome.serverId;
            }
        }

        history.push({
            attempt: nextAttempts,
            at: nowIso,
            status: outcome.apiStatus || outcome.status,
            http_status: outcome.httpStatus || null,
            message: outcome.message || null,
        });
        queueItem.attempt_history = history;
        queueStore.put(queueItem);

        if (entityStoreName) {
            const entityStore = tx.objectStore(entityStoreName);
            const entity = await requestToPromise(entityStore.get(queueItem.entity_uuid || queueItem.client_uuid));
            if (entity) {
                entity.sync_status = outcome.status;
                if (outcome.serverId !== undefined && outcome.serverId !== null) {
                    entity.server_id = outcome.serverId;
                }
                if (outcome.status === SYNC_STATUS.SYNCED) {
                    entity.synced_at = queueItem.synced_at;
                }
                entityStore.put(entity);
            }
        }

        // Release photo Blob from IndexedDB once synced while retaining metadata
        if (outcome.status === SYNC_STATUS.SYNCED && evidenceUuid) {
            const evidenceStore = tx.objectStore(OFFLINE_STORES.EVIDENCES);
            const evidence = await requestToPromise(evidenceStore.get(evidenceUuid));
            if (evidence) {
                evidence.blob = null;
                evidence.blob_released = true;
                evidence.sync_status = SYNC_STATUS.SYNCED;
                evidence.synced_at = queueItem.synced_at;
                evidenceStore.put(evidence);
            }
        }

        await transactionToPromise(tx);
        return queueItem;
    } finally {
        db.close();
    }
}

export async function retryQueueRecord(userId, clientUuid) {
    const db = await openDatabase(userId);
    try {
        const preTx = db.transaction([OFFLINE_STORES.SYNC_QUEUE], 'readonly');
        const current = await requestToPromise(preTx.objectStore(OFFLINE_STORES.SYNC_QUEUE).get(clientUuid));
        if (!current) {
            throw new Error('Record antrean tidak ditemukan.');
        }

        const entityStoreName = ENTITY_STORE_BY_TYPE[current.entity_type];
        const storeNames = entityStoreName ? [OFFLINE_STORES.SYNC_QUEUE, entityStoreName] : [OFFLINE_STORES.SYNC_QUEUE];
        const tx = db.transaction(storeNames, 'readwrite');
        const queueStore = tx.objectStore(OFFLINE_STORES.SYNC_QUEUE);
        const queueItem = await requestToPromise(queueStore.get(clientUuid));

        if (!queueItem) {
            await transactionToPromise(tx);
            return null;
        }

        queueItem.status = SYNC_STATUS.PENDING;
        queueItem.error_message = null;
        queueStore.put(queueItem);

        if (entityStoreName) {
            const entityStore = tx.objectStore(entityStoreName);
            const entity = await requestToPromise(entityStore.get(queueItem.entity_uuid || queueItem.client_uuid));
            if (entity) {
                entity.sync_status = SYNC_STATUS.PENDING;
                entityStore.put(entity);
            }
        }

        await transactionToPromise(tx);
        return queueItem;
    } finally {
        db.close();
    }
}

export async function retryAllFailedRecords(userId) {
    const failedItems = await getSyncQueue(userId, SYNC_STATUS.FAILED);
    let retried = 0;
    for (const item of failedItems) {
        const updated = await retryQueueRecord(userId, item.client_uuid);
        if (updated) retried += 1;
    }

    return { retried };
}

export async function getByKeyFromStore(userId, storeName, key) {
    return getByKey(userId, storeName, key);
}

export async function updateSyncQueueItem(userId, clientUuid, updates) {
    const db = await openDatabase(userId);
    const storeNames = [
        OFFLINE_STORES.SYNC_QUEUE,
        OFFLINE_STORES.PATROLS,
        OFFLINE_STORES.PATROL_CHECKPOINTS,
        OFFLINE_STORES.OBSERVATIONS,
        OFFLINE_STORES.PATROL_TRACKS,
        OFFLINE_STORES.INCIDENTS,
    ];

    try {
        const tx = db.transaction(storeNames, 'readwrite');
        const queueStore = tx.objectStore(OFFLINE_STORES.SYNC_QUEUE);
        const queueItem = await requestToPromise(queueStore.get(clientUuid));

        if (!queueItem) {
            return null;
        }

        const updatedQueueItem = { ...queueItem, ...updates };
        queueStore.put(updatedQueueItem);

        const entityStoreByType = {
            patrol_start: OFFLINE_STORES.PATROLS,
            patrol_finish: OFFLINE_STORES.PATROLS,
            patrol_checkpoint: OFFLINE_STORES.PATROL_CHECKPOINTS,
            patrol_track: OFFLINE_STORES.PATROL_TRACKS,
            observation: OFFLINE_STORES.OBSERVATIONS,
            incident: OFFLINE_STORES.INCIDENTS,
        };
        const entityStoreName = entityStoreByType[queueItem.entity_type];

        if (entityStoreName) {
            const entityStore = tx.objectStore(entityStoreName);
            const entity = await requestToPromise(entityStore.get(queueItem.entity_uuid || clientUuid));
            if (entity) {
                entity.sync_status = updates.status || entity.sync_status;
                if (updates.synced_at !== undefined) entity.synced_at = updates.synced_at;
                if (updates.error_message !== undefined) entity.error_message = updates.error_message;
                if (updates.entity_id !== undefined) entity.server_id = updates.entity_id;
                entityStore.put(entity);
            }
        }

        await transactionToPromise(tx);
        return updatedQueueItem;
    } finally {
        db.close();
    }
}

export async function updateLocalEntityStatus(userId, storeName, clientUuid, updates) {
    const db = await openDatabase(userId);

    try {
        const tx = db.transaction([storeName], 'readwrite');
        const store = tx.objectStore(storeName);
        const entity = await requestToPromise(store.get(clientUuid));

        if (!entity) {
            return null;
        }

        store.put({ ...entity, ...updates });
        await transactionToPromise(tx);
        return entity;
    } finally {
        db.close();
    }
}

export async function hasActiveInProgressPatrol(userId, excludePatrolId = null) {
    const [ref, localPatrols] = await Promise.all([
        getReferenceData(userId),
        getAllFromStore(userId, OFFLINE_STORES.PATROLS),
    ]);

    const statusByPatrolId = new Map();
    const codeByPatrolId = new Map();

    for (const patrol of ref.patrols) {
        statusByPatrolId.set(Number(patrol.id), patrol.status);
        codeByPatrolId.set(Number(patrol.id), patrol.code);
    }

    const sortedLocal = [...localPatrols].sort((a, b) => String(a.updated_at || a.created_at).localeCompare(String(b.updated_at || b.created_at)));
    for (const entry of sortedLocal) {
        if (entry.patrol_id) {
            statusByPatrolId.set(Number(entry.patrol_id), entry.status);
            if (entry.code) {
                codeByPatrolId.set(Number(entry.patrol_id), entry.code);
            }
        }
    }

    for (const [patrolId, status] of statusByPatrolId.entries()) {
        if (excludePatrolId && Number(excludePatrolId) === patrolId) {
            continue;
        }
        if (status === 'Berlangsung') {
            return { id: patrolId, code: codeByPatrolId.get(patrolId) || `#${patrolId}` };
        }
    }

    return null;
}

export async function getEffectivePatrolStatus(userId, patrolId, serverStatus) {
    const localPatrols = await getAllFromStore(userId, OFFLINE_STORES.PATROLS);
    const matching = localPatrols
        .filter((entry) => Number(entry.patrol_id) === Number(patrolId))
        .sort((a, b) => String(a.updated_at || a.created_at).localeCompare(String(b.updated_at || b.created_at)));

    if (matching.length === 0) {
        return { status: serverStatus, latestLocal: null };
    }

    const latestLocal = matching[matching.length - 1];
    return { status: latestLocal.status || serverStatus, latestLocal };
}

export async function getPatrolOfflineOverlay(userId, patrolId) {
    const targetId = Number(patrolId);
    const [patrols, checkpoints, observations, tracks, evidences] = await Promise.all([
        getAllFromStore(userId, OFFLINE_STORES.PATROLS),
        getAllFromStore(userId, OFFLINE_STORES.PATROL_CHECKPOINTS),
        getAllFromStore(userId, OFFLINE_STORES.OBSERVATIONS),
        getAllFromStore(userId, OFFLINE_STORES.PATROL_TRACKS),
        getAllFromStore(userId, OFFLINE_STORES.EVIDENCES),
    ]);

    const evidenceByParent = new Map();
    for (const ev of evidences) {
        if (ev.parent_uuid) {
            evidenceByParent.set(ev.parent_uuid, ev);
        }
    }

    const patrolTransitions = patrols
        .filter((item) => Number(item.patrol_id) === targetId)
        .sort((a, b) => String(a.updated_at || a.created_at).localeCompare(String(b.updated_at || b.created_at)));

    return {
        patrolTransitions,
        latestPatrolState: patrolTransitions.length > 0 ? patrolTransitions[patrolTransitions.length - 1] : null,
        checkpoints: checkpoints.filter((item) => Number(item.patrol_id) === targetId),
        observations: observations
            .filter((item) => Number(item.patrol_id) === targetId)
            .map((obs) => ({
                ...obs,
                evidence: obs.evidence_client_uuid ? (evidenceByParent.get(obs.client_uuid) || null) : null,
            }))
            .sort((a, b) => String(b.observed_at).localeCompare(String(a.observed_at))),
        tracks: tracks
            .filter((item) => Number(item.patrol_id) === targetId)
            .sort((a, b) => String(a.recorded_at).localeCompare(String(b.recorded_at))),
    };
}

export async function getOfflineObservationByUuid(userId, clientUuid) {
    if (!clientUuid) return null;
    return await getByKey(userId, OFFLINE_STORES.OBSERVATIONS, clientUuid);
}

export async function startPatrolOffline(userId, { patrolId, patrolClientUuid = null, patrolCode, forestAreaId, forestAreaName, serverStatus = 'Ditugaskan' }) {
    const effective = await getEffectivePatrolStatus(userId, patrolId, serverStatus);
    if (effective.status === 'Selesai') {
        throw new Error('Patroli sudah berstatus Selesai dan tidak dapat dimulai lagi.');
    }
    if (effective.status === 'Berlangsung') {
        throw new Error('Patroli ini sudah berstatus Berlangsung di perangkat.');
    }

    const activeOther = await hasActiveInProgressPatrol(userId, patrolId);
    if (activeOther) {
        throw new Error(`Selesaikan patroli yang sedang berlangsung (${activeOther.code}) sebelum memulai tugas lain.`);
    }

    const nowIso = new Date().toISOString();
    const clientUuid = generateUuid();
    const record = {
        client_uuid: clientUuid,
        user_id: Number(userId),
        patrol_id: Number(patrolId),
        patrol_client_uuid: patrolClientUuid,
        code: patrolCode,
        forest_area_id: forestAreaId ? Number(forestAreaId) : null,
        forest_area_name: forestAreaName || null,
        action: 'start',
        status: 'Berlangsung',
        started_at: nowIso,
        ended_at: null,
        created_at: nowIso,
        updated_at: nowIso,
        sync_status: SYNC_STATUS.PENDING,
    };

    const queueItem = buildQueueRecord({
        userId,
        entityType: 'patrol_start',
        clientUuid,
        entityUuid: clientUuid,
        payload: {
            patrol_id: Number(patrolId),
            patrol_client_uuid: patrolClientUuid,
            code: patrolCode,
            status: 'Berlangsung',
            started_at: nowIso,
        },
    });

    const db = await openDatabase(userId);
    try {
        const tx = db.transaction([OFFLINE_STORES.PATROLS, OFFLINE_STORES.SYNC_QUEUE], 'readwrite');
        tx.objectStore(OFFLINE_STORES.PATROLS).put(record);
        tx.objectStore(OFFLINE_STORES.SYNC_QUEUE).put(queueItem);
        await transactionToPromise(tx);
    } finally {
        db.close();
    }

    return { record, queueItem };
}

export async function finishPatrolOffline(userId, { patrolId, patrolClientUuid = null, patrolCode, serverStatus = 'Ditugaskan', startedAt = null, unvisitedCount = 0 }) {
    const effective = await getEffectivePatrolStatus(userId, patrolId, serverStatus);
    if (effective.status !== 'Berlangsung') {
        throw new Error('Hanya patroli berstatus Berlangsung yang dapat diakhiri.');
    }

    const nowIso = new Date().toISOString();
    const clientUuid = generateUuid();
    const resolvedStartedAt = startedAt || effective.latestLocal?.started_at || nowIso;

    const record = {
        client_uuid: clientUuid,
        user_id: Number(userId),
        patrol_id: Number(patrolId),
        patrol_client_uuid: patrolClientUuid,
        code: patrolCode,
        action: 'finish',
        status: 'Selesai',
        started_at: resolvedStartedAt,
        ended_at: nowIso,
        unvisited_count: Number(unvisitedCount),
        created_at: nowIso,
        updated_at: nowIso,
        sync_status: SYNC_STATUS.PENDING,
    };

    const queueItem = buildQueueRecord({
        userId,
        entityType: 'patrol_finish',
        clientUuid,
        entityUuid: clientUuid,
        payload: {
            patrol_id: Number(patrolId),
            patrol_client_uuid: patrolClientUuid,
            code: patrolCode,
            status: 'Selesai',
            started_at: resolvedStartedAt,
            ended_at: nowIso,
            unvisited_count: Number(unvisitedCount),
        },
    });

    const db = await openDatabase(userId);
    try {
        const tx = db.transaction([OFFLINE_STORES.PATROLS, OFFLINE_STORES.SYNC_QUEUE], 'readwrite');
        tx.objectStore(OFFLINE_STORES.PATROLS).put(record);
        tx.objectStore(OFFLINE_STORES.SYNC_QUEUE).put(queueItem);
        await transactionToPromise(tx);
    } finally {
        db.close();
    }

    return { record, queueItem };
}

export async function recordCheckpointOffline(userId, { patrolId, patrolClientUuid = null, plannedCheckpointId, checkpointId = null, sequence = null, checkpointName = '', checkpointCode = '', latitude, longitude, visitedAt = null, serverStatus = 'Berlangsung' }) {
    const effective = await getEffectivePatrolStatus(userId, patrolId, serverStatus);
    if (effective.status !== 'Berlangsung') {
        throw new Error('Checkpoint hanya dapat dicatat saat patroli Berlangsung.');
    }

    const lat = Number(latitude);
    const lng = Number(longitude);
    if (!Number.isFinite(lat) || !Number.isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
        throw new Error('Koordinat GPS kunjungan checkpoint tidak valid.');
    }

    const existingCheckpoints = await getAllFromStore(userId, OFFLINE_STORES.PATROL_CHECKPOINTS);
    const alreadyRecorded = existingCheckpoints.find(
        (cp) => Number(cp.patrol_id) === Number(patrolId) && Number(cp.planned_checkpoint_id) === Number(plannedCheckpointId),
    );
    if (alreadyRecorded) {
        return { record: alreadyRecorded, queueItem: null, duplicate: true };
    }

    const nowIso = visitedAt || new Date().toISOString();
    const clientUuid = generateUuid();
    const trackClientUuid = generateUuid();

    const record = {
        client_uuid: clientUuid,
        user_id: Number(userId),
        patrol_id: Number(patrolId),
        patrol_client_uuid: patrolClientUuid,
        planned_checkpoint_id: Number(plannedCheckpointId),
        checkpoint_id: checkpointId ? Number(checkpointId) : null,
        sequence: sequence ? Number(sequence) : null,
        checkpoint_name: checkpointName,
        checkpoint_code: checkpointCode,
        latitude: Number(lat.toFixed(7)),
        longitude: Number(lng.toFixed(7)),
        visited_at: nowIso,
        track_client_uuid: trackClientUuid,
        sync_status: SYNC_STATUS.PENDING,
    };

    const trackRecord = {
        client_uuid: trackClientUuid,
        user_id: Number(userId),
        patrol_id: Number(patrolId),
        patrol_client_uuid: patrolClientUuid,
        latitude: record.latitude,
        longitude: record.longitude,
        recorded_at: nowIso,
        source: 'checkpoint',
        sync_status: SYNC_STATUS.PENDING,
    };

    const queueItem = buildQueueRecord({
        userId,
        entityType: 'patrol_checkpoint',
        clientUuid,
        entityUuid: clientUuid,
        payload: {
            patrol_id: Number(patrolId),
            patrol_client_uuid: patrolClientUuid,
            planned_checkpoint_id: Number(plannedCheckpointId),
            checkpoint_id: record.checkpoint_id,
            latitude: record.latitude,
            longitude: record.longitude,
            visited_at: nowIso,
            track_client_uuid: trackClientUuid,
        },
    });

    const db = await openDatabase(userId);
    try {
        const tx = db.transaction([OFFLINE_STORES.PATROL_CHECKPOINTS, OFFLINE_STORES.PATROL_TRACKS, OFFLINE_STORES.SYNC_QUEUE], 'readwrite');
        tx.objectStore(OFFLINE_STORES.PATROL_CHECKPOINTS).put(record);
        tx.objectStore(OFFLINE_STORES.PATROL_TRACKS).put(trackRecord);
        tx.objectStore(OFFLINE_STORES.SYNC_QUEUE).put(queueItem);
        await transactionToPromise(tx);
    } finally {
        db.close();
    }

    return { record, trackRecord, queueItem, duplicate: false };
}

export async function recordObservationOffline(userId, {
    patrolId,
    patrolClientUuid = null,
    forestAreaId = null,
    category,
    description,
    latitude,
    longitude,
    locationRecordedAt,
    photo = null,
    serverStatus = 'Berlangsung',
}) {
    const effective = await getEffectivePatrolStatus(userId, patrolId, serverStatus);
    if (effective.status !== 'Berlangsung') {
        throw new Error('Observasi hanya dapat ditambahkan saat patroli Berlangsung.');
    }

    if (!OBSERVATION_CATEGORIES.includes(category)) {
        throw new Error('Kategori observasi tidak valid.');
    }

    const trimmedDesc = String(description || '').trim();
    if (trimmedDesc.length === 0) {
        throw new Error('Catatan observasi wajib diisi.');
    }
    if (trimmedDesc.length < 5) {
        throw new Error('Catatan observasi minimal 5 karakter setelah trim.');
    }

    const lat = Number(latitude);
    const lng = Number(longitude);
    if (String(latitude ?? '').trim() === '' || String(longitude ?? '').trim() === '' || !Number.isFinite(lat) || !Number.isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
        throw new Error('Lokasi kejadian belum ditentukan. Ambil lokasi GPS atau pilih titik pada peta.');
    }

    const recordedIso = locationRecordedAt || new Date().toISOString();
    if (new Date(recordedIso).getTime() > Date.now() + 60000) {
        throw new Error('Waktu pengambilan lokasi GPS tidak boleh di masa depan.');
    }

    const nowIso = new Date().toISOString();
    const clientUuid = generateUuid();
    let evidenceRecord = null;
    let evidenceClientUuid = null;

    if (photo && photo.blob) {
        evidenceClientUuid = generateUuid();
        evidenceRecord = {
            client_uuid: evidenceClientUuid,
            user_id: Number(userId),
            parent_type: 'observation',
            parent_uuid: clientUuid,
            blob: photo.blob,
            mime_type: photo.mimeType,
            file_size: photo.fileSize,
            file_name: photo.fileName,
            latitude: Number(lat.toFixed(7)),
            longitude: Number(lng.toFixed(7)),
            captured_at: nowIso,
            sync_status: SYNC_STATUS.PENDING,
        };
    }

    const record = {
        client_uuid: clientUuid,
        user_id: Number(userId),
        patrol_id: Number(patrolId),
        patrol_client_uuid: patrolClientUuid,
        forest_area_id: forestAreaId ? Number(forestAreaId) : null,
        category,
        description: trimmedDesc,
        latitude: Number(lat.toFixed(7)),
        longitude: Number(lng.toFixed(7)),
        location_recorded_at: recordedIso,
        observed_at: nowIso,
        evidence_client_uuid: evidenceClientUuid,
        sync_status: SYNC_STATUS.PENDING,
    };

    const queueItem = buildQueueRecord({
        userId,
        entityType: 'observation',
        clientUuid,
        entityUuid: clientUuid,
        payload: {
            patrol_id: Number(patrolId),
            patrol_client_uuid: patrolClientUuid,
            category,
            description: trimmedDesc,
            latitude: record.latitude,
            longitude: record.longitude,
            location_recorded_at: recordedIso,
            observed_at: nowIso,
            evidence_client_uuid: evidenceClientUuid,
        },
    });

    const storeNames = evidenceRecord
        ? [OFFLINE_STORES.OBSERVATIONS, OFFLINE_STORES.EVIDENCES, OFFLINE_STORES.SYNC_QUEUE]
        : [OFFLINE_STORES.OBSERVATIONS, OFFLINE_STORES.SYNC_QUEUE];

    const db = await openDatabase(userId);
    try {
        const tx = db.transaction(storeNames, 'readwrite');
        tx.objectStore(OFFLINE_STORES.OBSERVATIONS).put(record);
        if (evidenceRecord) {
            tx.objectStore(OFFLINE_STORES.EVIDENCES).put(evidenceRecord);
        }
        tx.objectStore(OFFLINE_STORES.SYNC_QUEUE).put(queueItem);
        await transactionToPromise(tx);
    } finally {
        db.close();
    }

    return { record, evidenceRecord, queueItem };
}

export async function bufferTrackPointOffline(userId, { patrolId, patrolClientUuid = null, clientUuid = null, latitude, longitude, recordedAt = null }) {
    const lat = Number(latitude);
    const lng = Number(longitude);
    if (!Number.isFinite(lat) || !Number.isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
        throw new Error('Titik koordinat rute tidak valid.');
    }

    const trackUuid = clientUuid || generateUuid();
    const recordedIso = recordedAt || new Date().toISOString();

    const record = {
        client_uuid: trackUuid,
        user_id: Number(userId),
        patrol_id: Number(patrolId),
        patrol_client_uuid: patrolClientUuid,
        latitude: Number(lat.toFixed(7)),
        longitude: Number(lng.toFixed(7)),
        recorded_at: recordedIso,
        source: 'gps',
        sync_status: SYNC_STATUS.PENDING,
    };

    const queueItem = buildQueueRecord({
        userId,
        entityType: 'patrol_track',
        clientUuid: trackUuid,
        entityUuid: trackUuid,
        payload: {
            patrol_id: Number(patrolId),
            patrol_client_uuid: patrolClientUuid,
            latitude: record.latitude,
            longitude: record.longitude,
            recorded_at: recordedIso,
        },
    });

    const db = await openDatabase(userId);
    try {
        const tx = db.transaction([OFFLINE_STORES.PATROL_TRACKS, OFFLINE_STORES.SYNC_QUEUE], 'readwrite');
        tx.objectStore(OFFLINE_STORES.PATROL_TRACKS).put(record);
        tx.objectStore(OFFLINE_STORES.SYNC_QUEUE).put(queueItem);
        await transactionToPromise(tx);
    } finally {
        db.close();
    }

    return { record, queueItem };
}

export async function markTracksSynced(userId, clientUuids) {
    if (!Array.isArray(clientUuids) || clientUuids.length === 0) return;

    const syncedAt = new Date().toISOString();
    const db = await openDatabase(userId);
    try {
        const tx = db.transaction([OFFLINE_STORES.PATROL_TRACKS, OFFLINE_STORES.SYNC_QUEUE], 'readwrite');
        const trackStore = tx.objectStore(OFFLINE_STORES.PATROL_TRACKS);
        const queueStore = tx.objectStore(OFFLINE_STORES.SYNC_QUEUE);

        for (const uuid of clientUuids) {
            const track = await requestToPromise(trackStore.get(uuid));
            if (track) {
                track.sync_status = SYNC_STATUS.SYNCED;
                trackStore.put(track);
            }
            const q = await requestToPromise(queueStore.get(uuid));
            if (q) {
                q.status = SYNC_STATUS.SYNCED;
                q.synced_at = syncedAt;
                q.last_attempt_at = syncedAt;
                queueStore.put(q);
            }
        }

        await transactionToPromise(tx);
    } finally {
        db.close();
    }
}

export async function createIncidentOffline(userId, {
    clientUuid = null,
    incidentTypeId,
    incidentTypeName = '',
    forestAreaId,
    forestAreaName = '',
    patrolId = null,
    patrolClientUuid = null,
    sourceObservationId = null,
    sourceObservationUuid = null,
    occurredAt,
    description,
    latitude,
    longitude,
    gpsAccuracy = null,
    photo,
}) {
    if (!incidentTypeId) {
        throw new Error('Kategori insiden wajib dipilih.');
    }
    if (!forestAreaId) {
        throw new Error('Kawasan hutan wajib dipilih.');
    }

    const occurredDate = occurredAt ? new Date(occurredAt) : null;
    if (!occurredDate || Number.isNaN(occurredDate.getTime())) {
        throw new Error('Waktu kejadian wajib diisi.');
    }
    if (occurredDate.getTime() > Date.now() + 60000) {
        throw new Error('Waktu kejadian tidak boleh melebihi waktu sekarang.');
    }

    const desc = String(description || '');
    if (desc.trim().length === 0) {
        throw new Error('Deskripsi laporan wajib diisi.');
    }
    if (desc.trim().length < 15) {
        throw new Error('Uraian kejadian minimal harus 15 karakter.');
    }
    if (desc.length > 2000) {
        throw new Error('Deskripsi laporan maksimal 2000 karakter.');
    }

    const lat = Number(latitude);
    const lng = Number(longitude);
    if (String(latitude ?? '').trim() === '' || String(longitude ?? '').trim() === '' || !Number.isFinite(lat) || !Number.isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
        throw new Error('Lokasi kejadian belum ditentukan. Ambil lokasi GPS atau pilih titik pada peta.');
    }
    if (!isWithinWestJava(lat, lng)) {
        throw new Error('Titik koordinat kejadian berada di luar wilayah cakupan Jawa Barat.');
    }

    if (!photo || !photo.blob) {
        throw new Error('File foto bukti wajib dilampirkan.');
    }

    const incidentUuid = clientUuid || generateUuid();
    const evidenceUuid = generateUuid();
    const reportedAtIso = new Date().toISOString();
    const occurredAtIso = occurredDate.toISOString();

    const evidenceRecord = {
        client_uuid: evidenceUuid,
        user_id: Number(userId),
        parent_type: 'incident',
        parent_uuid: incidentUuid,
        blob: photo.blob,
        mime_type: photo.mimeType,
        file_size: photo.fileSize,
        file_name: photo.fileName,
        latitude: Number(lat.toFixed(7)),
        longitude: Number(lng.toFixed(7)),
        captured_at: occurredAtIso,
        sync_status: SYNC_STATUS.PENDING,
    };

    const incidentRecord = {
        client_uuid: incidentUuid,
        user_id: Number(userId),
        incident_type_id: Number(incidentTypeId),
        incident_type_name: incidentTypeName,
        forest_area_id: Number(forestAreaId),
        forest_area_name: forestAreaName,
        patrol_id: patrolId ? Number(patrolId) : null,
        patrol_client_uuid: patrolClientUuid || null,
        source_observation_id: sourceObservationId ? Number(sourceObservationId) : null,
        source_observation_uuid: sourceObservationUuid || null,
        description: desc,
        latitude: Number(lat.toFixed(7)),
        longitude: Number(lng.toFixed(7)),
        gps_accuracy: gpsAccuracy !== null && gpsAccuracy !== '' && Number.isFinite(Number(gpsAccuracy))
            ? Number(Number(gpsAccuracy).toFixed(2))
            : null,
        occurred_at: occurredAtIso,
        reported_at: reportedAtIso,
        evidence_client_uuid: evidenceUuid,
        sync_status: SYNC_STATUS.PENDING,
    };

    const queueItem = buildQueueRecord({
        userId,
        entityType: 'incident',
        clientUuid: incidentUuid,
        entityUuid: incidentUuid,
        payload: {
            incident_type_id: incidentRecord.incident_type_id,
            forest_area_id: incidentRecord.forest_area_id,
            patrol_id: incidentRecord.patrol_id,
            patrol_client_uuid: incidentRecord.patrol_client_uuid,
            source_observation_id: incidentRecord.source_observation_id,
            source_observation_uuid: incidentRecord.source_observation_uuid,
            description: incidentRecord.description,
            latitude: incidentRecord.latitude,
            longitude: incidentRecord.longitude,
            gps_accuracy: incidentRecord.gps_accuracy,
            occurred_at: occurredAtIso,
            reported_at: reportedAtIso,
            evidence_client_uuid: evidenceUuid,
        },
    });

    const db = await openDatabase(userId);
    try {
        const tx = db.transaction([OFFLINE_STORES.INCIDENTS, OFFLINE_STORES.EVIDENCES, OFFLINE_STORES.SYNC_QUEUE], 'readwrite');
        tx.objectStore(OFFLINE_STORES.INCIDENTS).put(incidentRecord);
        tx.objectStore(OFFLINE_STORES.EVIDENCES).put(evidenceRecord);
        tx.objectStore(OFFLINE_STORES.SYNC_QUEUE).put(queueItem);
        await transactionToPromise(tx);
    } finally {
        db.close();
    }

    return { record: incidentRecord, evidenceRecord, queueItem };
}

export async function checkStorageQuota() {
    const result = {
        supported: typeof navigator !== 'undefined' && Boolean(navigator.storage),
        usage: null,
        quota: null,
        usagePercent: null,
        persisted: false,
    };

    if (!result.supported) {
        return result;
    }

    try {
        if (typeof navigator.storage.persisted === 'function') {
            result.persisted = await navigator.storage.persisted();
        }
        if (!result.persisted && typeof navigator.storage.persist === 'function') {
            result.persisted = await navigator.storage.persist();
        }
    } catch {
        // Browser policy may reject persist silently
    }

    try {
        if (typeof navigator.storage.estimate === 'function') {
            const estimate = await navigator.storage.estimate();
            result.usage = typeof estimate.usage === 'number' ? estimate.usage : null;
            result.quota = typeof estimate.quota === 'number' ? estimate.quota : null;
            if (result.usage !== null && result.quota && result.quota > 0) {
                result.usagePercent = Number(((result.usage / result.quota) * 100).toFixed(2));
            }
        }
    } catch {
        // Ignore estimate error
    }

    return result;
}
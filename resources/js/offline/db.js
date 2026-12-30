export const DB_VERSION = 2;

let storageRole = 'ranger';

export function setStorageRole(role) {
    storageRole = role === 'citizen' ? 'citizen' : 'ranger';
}

export const OFFLINE_STORES = {
    PATROLS: 'patrols',
    PATROL_CHECKPOINTS: 'patrol_checkpoints',
    OBSERVATIONS: 'observations',
    PATROL_TRACKS: 'patrol_tracks',
    INCIDENTS: 'incidents',
    EVIDENCES: 'evidences',
    SYNC_QUEUE: 'sync_queue',
    REFERENCE_CACHE: 'reference_cache',
};

export function getDatabaseName(userId) {
    const normalized = Number(userId);
    if (!Number.isInteger(normalized) || normalized <= 0) {
        throw new Error('User ID tidak valid untuk penyimpanan offline.');
    }

    return `forestguard_${storageRole}_u${normalized}`;
}

export function requestToPromise(request) {
    return new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error || new Error('Operasi IndexedDB gagal.'));
    });
}

export function transactionToPromise(transaction) {
    return new Promise((resolve, reject) => {
        transaction.oncomplete = () => resolve();
        transaction.onerror = () => reject(transaction.error || new Error('Transaksi IndexedDB gagal.'));
        transaction.onabort = () => reject(transaction.error || new Error('Transaksi IndexedDB dibatalkan.'));
    });
}

export function openDatabase(userId) {
    return new Promise((resolve, reject) => {
        if (typeof indexedDB === 'undefined') {
            reject(new Error('Browser tidak mendukung IndexedDB untuk penyimpanan offline.'));
            return;
        }

        const dbName = getDatabaseName(userId);
        const request = indexedDB.open(dbName, DB_VERSION);

        request.onupgradeneeded = (event) => {
            const db = event.target.result;

            if (!db.objectStoreNames.contains(OFFLINE_STORES.PATROLS)) {
                const patrols = db.createObjectStore(OFFLINE_STORES.PATROLS, { keyPath: 'client_uuid' });
                patrols.createIndex('by_id', 'id', { unique: false });
                patrols.createIndex('by_status', 'status', { unique: false });
                patrols.createIndex('by_sync_status', 'sync_status', { unique: false });
            }

            if (!db.objectStoreNames.contains(OFFLINE_STORES.PATROL_CHECKPOINTS)) {
                const cps = db.createObjectStore(OFFLINE_STORES.PATROL_CHECKPOINTS, { keyPath: 'client_uuid' });
                cps.createIndex('by_patrol_id', 'patrol_id', { unique: false });
                cps.createIndex('by_patrol_uuid', 'patrol_client_uuid', { unique: false });
                cps.createIndex('by_planned_id', 'planned_checkpoint_id', { unique: false });
                cps.createIndex('by_sync_status', 'sync_status', { unique: false });
            }

            if (!db.objectStoreNames.contains(OFFLINE_STORES.OBSERVATIONS)) {
                const obs = db.createObjectStore(OFFLINE_STORES.OBSERVATIONS, { keyPath: 'client_uuid' });
                obs.createIndex('by_patrol_id', 'patrol_id', { unique: false });
                obs.createIndex('by_patrol_uuid', 'patrol_client_uuid', { unique: false });
                obs.createIndex('by_sync_status', 'sync_status', { unique: false });
            }

            if (!db.objectStoreNames.contains(OFFLINE_STORES.PATROL_TRACKS)) {
                const tracks = db.createObjectStore(OFFLINE_STORES.PATROL_TRACKS, { keyPath: 'client_uuid' });
                tracks.createIndex('by_patrol_id', 'patrol_id', { unique: false });
                tracks.createIndex('by_patrol_uuid', 'patrol_client_uuid', { unique: false });
                tracks.createIndex('by_sync_status', 'sync_status', { unique: false });
            }

            if (!db.objectStoreNames.contains(OFFLINE_STORES.INCIDENTS)) {
                const incidents = db.createObjectStore(OFFLINE_STORES.INCIDENTS, { keyPath: 'client_uuid' });
                incidents.createIndex('by_patrol_id', 'patrol_id', { unique: false });
                incidents.createIndex('by_sync_status', 'sync_status', { unique: false });
            }

            if (!db.objectStoreNames.contains(OFFLINE_STORES.EVIDENCES)) {
                const evidences = db.createObjectStore(OFFLINE_STORES.EVIDENCES, { keyPath: 'client_uuid' });
                evidences.createIndex('by_parent_uuid', 'parent_uuid', { unique: false });
                evidences.createIndex('by_sync_status', 'sync_status', { unique: false });
            }

            if (!db.objectStoreNames.contains(OFFLINE_STORES.SYNC_QUEUE)) {
                const queue = db.createObjectStore(OFFLINE_STORES.SYNC_QUEUE, { keyPath: 'client_uuid' });
                queue.createIndex('by_status', 'status', { unique: false });
                queue.createIndex('by_entity_type', 'entity_type', { unique: false });
                queue.createIndex('by_created_at', 'created_at', { unique: false });
                queue.createIndex('by_entity_uuid', 'entity_uuid', { unique: false });
            } else if (event.oldVersion < 2) {
                const queue = event.target.transaction.objectStore(OFFLINE_STORES.SYNC_QUEUE);
                if (!queue.indexNames.contains('by_entity_uuid')) {
                    queue.createIndex('by_entity_uuid', 'entity_uuid', { unique: false });
                }
            }

            if (!db.objectStoreNames.contains(OFFLINE_STORES.REFERENCE_CACHE)) {
                db.createObjectStore(OFFLINE_STORES.REFERENCE_CACHE, { keyPath: 'key' });
            }
        };

        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error || new Error('Gagal membuka IndexedDB.'));
    });
}

import Dexie from 'dexie';

/**
 * The cashier screen's local database (IndexedDB). It holds what must
 * survive a closed tab, a reload or a dead network:
 *   outbox    paid orders the server has not confirmed yet
 *   rejected  orders the server refused (kept for a manager to look at)
 *   kv        small values: the last catalog and session snapshot per register
 */
export function openDb(name = 'nuqta-pos') {
    const db = new Dexie(name);
    db.version(1).stores({
        outbox: 'client_uuid, session_id, queued_at',
        rejected: 'client_uuid, rejected_at',
        kv: 'key',
    });
    return db;
}

export const db = openDb();

export function kvStore(database = db) {
    return {
        async get(key, fallback = null) {
            return (await database.kv.get(key))?.value ?? fallback;
        },
        set(key, value) {
            return database.kv.put({ key, value: plain(value) });
        },
        delete(key) {
            return database.kv.delete(key);
        },
    };
}

export const kv = kvStore();

/** Vue's reactive proxies cannot go into IndexedDB; plain JSON copies can. */
export const plain = (value) => (value === undefined ? null : JSON.parse(JSON.stringify(value)));

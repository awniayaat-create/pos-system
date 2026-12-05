import axios from 'axios';
import { db as defaultDb, plain } from './db';

/**
 * Orders waiting to reach the server. Every paid order is written here
 * (IndexedDB) before the receipt prints, then sent in batches; a network
 * failure only delays it. The server records each client_uuid once, so
 * resending is always safe.
 */
export function createOutbox(db = defaultDb, post = (url, body) => axios.post(url, body)) {
    let migrated = false;

    /** Orders that phase 1 kept in localStorage move into IndexedDB once. */
    async function migrateLegacy() {
        if (migrated || typeof localStorage === 'undefined') return;
        migrated = true;
        for (const [key, table] of [['pos.outbox', db.outbox], ['pos.rejected', db.rejected]]) {
            const legacy = JSON.parse(localStorage.getItem(key) ?? '[]');
            if (!legacy.length) continue;
            await table.bulkPut(legacy.map((o) => ({ ...o, queued_at: o.queued_at ?? Date.now(), rejected_at: o.rejected_at ?? Date.now() })));
            localStorage.removeItem(key);
        }
    }

    return {
        migrateLegacy,

        async add(payload) {
            await migrateLegacy();
            await db.outbox.put({ ...plain(payload), queued_at: Date.now() });
        },

        async pending() {
            await migrateLegacy();
            return db.outbox.orderBy('queued_at').toArray();
        },

        async count() {
            await migrateLegacy();
            return db.outbox.count();
        },

        async rejected() {
            return db.rejected.orderBy('rejected_at').reverse().toArray();
        },

        async rejectedCount() {
            return db.rejected.count();
        },

        /** Orders of a session that are still on this device. */
        async pendingForSession(sessionId) {
            return db.outbox.where('session_id').equals(sessionId).count();
        },

        /**
         * Sends what is waiting, oldest first. Returns the server's results;
         * throws only when the server cannot be reached.
         */
        async flush(url, batchSize = 50) {
            await migrateLegacy();
            const results = [];
            for (;;) {
                const batch = await db.outbox.orderBy('queued_at').limit(batchSize).toArray();
                if (!batch.length) break;
                const { data } = await post(url, { orders: batch.map(({ queued_at, ...order }) => order) });
                const answered = new Set();
                await db.transaction('rw', db.outbox, db.rejected, async () => {
                    for (const r of data.results ?? []) {
                        answered.add(r.client_uuid);
                        if (r.status === 'rejected') {
                            const order = batch.find((o) => o.client_uuid === r.client_uuid);
                            if (order) await db.rejected.put({ ...order, rejection: r, rejected_at: Date.now() });
                        }
                        await db.outbox.delete(r.client_uuid);
                    }
                });
                results.push(...(data.results ?? []));
                if (!batch.some((o) => answered.has(o.client_uuid))) break; // the server answered nothing: try later
            }
            return results;
        },

        async clearRejected(uuid) {
            await db.rejected.delete(uuid);
        },
    };
}

export const outbox = createOutbox();

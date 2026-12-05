import axios from 'axios';

/**
 * Orders waiting to reach the server. Every paid order is written here
 * before the receipt prints, then sent in batches; a network failure only
 * delays it. The server records each client_uuid once, so resending is safe.
 *
 * Phase 1 keeps the outbox in localStorage; phase 2 moves it to IndexedDB
 * with a service worker so the screen also loads without the server.
 */
const KEY = 'pos.outbox';
const REJECTED = 'pos.rejected';
const read = (key) => JSON.parse(localStorage.getItem(key) ?? '[]');
const write = (key, list) => localStorage.setItem(key, JSON.stringify(list));

export const outbox = {
    pending: () => read(KEY),
    rejected: () => read(REJECTED),

    add(payload) {
        write(KEY, [...read(KEY), payload]);
    },

    /** Sends what is waiting. Returns the server's results; throws only on network errors. */
    async flush(url, batchSize = 50) {
        const results = [];
        let pending = read(KEY);
        while (pending.length) {
            const batch = pending.slice(0, batchSize);
            const { data } = await axios.post(url, { orders: batch });
            const done = new Set();
            for (const r of data.results) {
                done.add(r.client_uuid);
                if (r.status === 'rejected') {
                    const payload = batch.find((o) => o.client_uuid === r.client_uuid);
                    write(REJECTED, [...read(REJECTED), { ...payload, rejection: r }]);
                }
                results.push(r);
            }
            pending = read(KEY).filter((o) => !done.has(o.client_uuid));
            write(KEY, pending);
            if (done.size === 0) break;
        }
        return results;
    },

    clearRejected(uuid) {
        write(REJECTED, read(REJECTED).filter((o) => o.client_uuid !== uuid));
    },
};

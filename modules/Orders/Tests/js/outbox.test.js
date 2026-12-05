import 'fake-indexeddb/auto';
import { beforeEach, describe, expect, it } from 'vitest';
import { openDb } from '../../resources/js/pos/db';
import { createOutbox } from '../../resources/js/pos/outbox';

let n = 0;
const order = (uuid, sessionId = 1) => ({ client_uuid: uuid, session_id: sessionId, lines: [], payments: [] });

describe('outbox', () => {
    let db;
    beforeEach(() => {
        db = openDb(`test-${++n}`);
    });

    it('keeps orders until the server answers, oldest first', async () => {
        const sent = [];
        const box = createOutbox(db, async (url, body) => {
            sent.push(body.orders.map((o) => o.client_uuid));
            return { data: { results: body.orders.map((o) => ({ client_uuid: o.client_uuid, status: 'accepted' })) } };
        });
        await box.add(order('a'));
        await box.add(order('b'));
        await box.add(order('c'));
        expect(await box.count()).toBe(3);

        const results = await box.flush('/sync', 2);
        expect(sent).toEqual([['a', 'b'], ['c']]);
        expect(results).toHaveLength(3);
        expect(await box.count()).toBe(0);
    });

    it('does not send the local queue time', async () => {
        let body;
        const box = createOutbox(db, async (url, b) => {
            body = b;
            return { data: { results: [] } };
        });
        await box.add(order('a'));
        await box.flush('/sync');
        expect(body.orders[0]).not.toHaveProperty('queued_at');
        expect(await box.count()).toBe(1); // nothing answered: still waiting
    });

    it('moves refused orders aside and keeps them', async () => {
        const box = createOutbox(db, async (url, body) => ({
            data: { results: body.orders.map((o) => ({ client_uuid: o.client_uuid, status: o.client_uuid === 'bad' ? 'rejected' : 'duplicate', reason: 'session_closed' })) },
        }));
        await box.add(order('ok'));
        await box.add(order('bad'));
        await box.flush('/sync');
        expect(await box.count()).toBe(0);
        const rejected = await box.rejected();
        expect(rejected.map((o) => o.client_uuid)).toEqual(['bad']);
        expect(rejected[0].rejection.reason).toBe('session_closed');
        await box.clearRejected('bad');
        expect(await box.rejectedCount()).toBe(0);
    });

    it('keeps everything when the network fails', async () => {
        const box = createOutbox(db, async () => { throw new Error('Network Error'); });
        await box.add(order('a', 7));
        await expect(box.flush('/sync')).rejects.toThrow('Network Error');
        expect(await box.pendingForSession(7)).toBe(1);
    });

    it('accepts Vue proxies and resends the same order only once', async () => {
        const box = createOutbox(db, async () => ({ data: { results: [] } }));
        const reactiveLike = new Proxy(order('a'), {});
        await box.add(reactiveLike);
        await box.add(order('a'));
        expect(await box.count()).toBe(1);
    });
});

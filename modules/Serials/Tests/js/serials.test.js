import { beforeEach, describe, expect, it } from 'vitest';
import { addSerial, missing, payCheck, serials, warrantyUntil } from '../../resources/js/serials';

describe('serial numbers on the cashier screen', () => {
    beforeEach(() => {
        serials.products = { 7: 12, 8: 0 };
        serials.asking = null;
    });

    it('needs one serial per unit of a tracked product', () => {
        const line = { key: 'a', product_id: 7, quantity: '2', serials: [] };
        expect(missing(line)).toBe(2);
        expect(missing({ key: 'b', product_id: 9, quantity: '3' })).toBe(0);
        const order = { lines: [line] };
        expect(addSerial(order, line, ' 356789012345678 ')).toBe(true);
        expect(addSerial(order, line, '356789012345678')).toBe(false); // same unit twice
        expect(missing(line)).toBe(1);
    });

    it('stops the payment and opens the first line missing serials', () => {
        const order = { lines: [{ key: 'x', product_id: 1, quantity: '1' }, { key: 'y', product_id: 8, quantity: '1', serials: [] }] };
        expect(payCheck(order)).toBe(true);
        expect(serials.asking).toBe('y');
        order.lines[1].serials = ['A1'];
        expect(payCheck(order)).toBe(false);
    });

    it('adds the warranty months, keeping to the end of a short month', () => {
        expect(warrantyUntil(7, new Date(2026, 0, 31))).toBe('2027-01-31');
        serials.products[7] = 1;
        expect(warrantyUntil(7, new Date(2026, 0, 31))).toBe('2026-02-28');
        expect(warrantyUntil(8, new Date(2026, 0, 31))).toBe(null);
    });
});

import { describe, expect, it } from 'vitest';
import { displayState, paidState } from '../../resources/js/display-state';

describe('displayState', () => {
    it('is idle without lines', () => {
        expect(displayState({ lines: [] }, { lines: [] }).status).toBe('idle');
        expect(displayState(null, null).status).toBe('idle');
    });
    it('shows lines with their totals and the total with the tip', () => {
        const order = { lines: [{ name: 'Kebab', quantity: '2.000', combo: { name: 'Meal' }, options: [{ name: 'Big' }] }], tip: 500, order_type: 'Dine-in' };
        const priced = { lines: [{ total: 9000 }], discount: 0, service: 900, tax: 0, total: 9900 };
        const s = displayState(order, priced);
        expect(s).toMatchObject({ status: 'order', total: 10400, service: 900, tip: 500, order_type: 'Dine-in' });
        expect(s.lines[0]).toEqual({ name: 'Kebab', quantity: '2', total: 9000, note: 'Meal · Big' });
    });
    it('shows the change after payment', () => {
        expect(paidState({ total: 9000, tip: 1000, change: 5000 })).toEqual({ status: 'paid', lines: [], total: 10000, change: 5000, tip: 1000 });
    });
});

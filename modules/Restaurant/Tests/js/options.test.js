import { describe, expect, it } from 'vitest';
import { checkChoice, groupsFor, toggleOption, ticketLines, unsentCount } from '../../resources/js/options';
import { kitchenOps } from '../../resources/js/kitchen-print';

const options = {
    groups: [
        { id: 1, name: 'Size', min: 1, max: 1, options: [{ id: 10, name: 'Small', price: 0 }, { id: 11, name: 'Large', price: 1000 }] },
        { id: 2, name: 'Extras', min: 0, max: 2, options: [{ id: 20, name: 'Cheese', price: 500 }, { id: 21, name: 'Egg', price: 250 }, { id: 22, name: 'Bacon', price: 750 }] },
    ],
    products: { 5: [1, 2] },
};

describe('options', () => {
    it('finds a product\'s groups in order', () => {
        expect(groupsFor(options, 5).map((g) => g.name)).toEqual(['Size', 'Extras']);
        expect(groupsFor(options, 6)).toEqual([]);
    });

    it('treats a one-choice group like radio buttons and stops at the maximum', () => {
        const groups = groupsFor(options, 5);
        let picked = toggleOption(groups, new Set(), { id: 10 });
        picked = toggleOption(groups, picked, { id: 11 });
        expect([...picked]).toEqual([11]);
        picked = toggleOption(groups, picked, { id: 20 });
        picked = toggleOption(groups, picked, { id: 21 });
        picked = toggleOption(groups, picked, { id: 22 });
        expect([...picked].sort()).toEqual([11, 20, 21]);
        picked = toggleOption(groups, picked, { id: 20 });
        expect(picked.has(20)).toBe(false);
    });

    it('checks the minimum', () => {
        const groups = groupsFor(options, 5);
        expect(checkChoice(groups, new Set([20]))).toEqual({ 1: 'min' });
        expect(checkChoice(groups, new Set([10]))).toEqual({});
    });
});

describe('tickets', () => {
    it('keeps only what the server stores and counts what the kitchen has not seen', () => {
        const lines = [{ key: 'a', product_id: 5, name: 'Burger', quantity: '3', unit_price: 7000, taxes: [{ id: 1 }], sent: '1', options: [{ id: 11, name: 'Large', price: 1000 }] }];
        expect(ticketLines(lines)[0]).not.toHaveProperty('taxes');
        expect(ticketLines(lines)[0].options).toHaveLength(1);
        expect(unsentCount(lines)).toBe(2);
    });

    it('prints a kitchen ticket with options, notes and voids', () => {
        const ops = kitchenOps({ table: 'T4', number: 12, station: 'Grill', created_at: '2026-12-05T18:30:00Z', items: [
            { name: 'Kebab', quantity: 2, options: ['Spicy'], note: 'no onion' },
            { name: 'Tikka', quantity: -1, void: true, options: [] },
        ] }, { void: 'إلغاء' });
        const texts = ops.filter((o) => o.type === 'text').map((o) => o.text);
        expect(texts[0]).toBe('T4');
        expect(texts).toContain('2 × Kebab');
        expect(texts).toContain('Spicy');
        expect(texts).toContain('» no onion');
        expect(texts).toContain('إلغاء: 1 × Tikka');
    });
});

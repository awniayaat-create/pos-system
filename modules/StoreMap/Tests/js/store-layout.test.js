import { describe, expect, it } from 'vitest';
import { bayCount, findLocations, fixtureFrame, fixtureHeight, groupPlaces, levelHeight, lowSlots, productColor, searchPlaced, slotBox } from '../../resources/js/store-layout';

const shelf = { id: 1, kind: 'shelf', x: 0, y: 0, w: 6, h: 2, rotation: 0, levels: 4, bays: 0, slots: [] };

describe('fixtures', () => {
    it('turns the front with the rotation', () => {
        expect(fixtureFrame(shelf)).toMatchObject({ length: 6, depth: 2, angle: 0 });
        expect(fixtureFrame({ ...shelf, w: 2, h: 6, rotation: 90 })).toMatchObject({ length: 6, depth: 2 });
        expect(fixtureFrame({ ...shelf, rotation: 90 }).angle).toBeCloseTo(Math.PI / 2);
        expect(fixtureFrame({ ...shelf, rotation: 90 }, true).angle).toBeCloseTo(-Math.PI / 2);
    });

    it('has two places per cell of its front unless set by hand', () => {
        expect(bayCount(shelf)).toBe(12);
        expect(bayCount({ ...shelf, bays: 5 })).toBe(5);
        expect(bayCount({ ...shelf, w: 2, h: 6, rotation: 270 })).toBe(12);
    });

    it('stacks levels upward and is as tall as its levels', () => {
        expect(levelHeight('shelf', 2)).toBeGreaterThan(levelHeight('shelf', 1));
        expect(levelHeight('table', 1)).toBe(1.5);
        expect(fixtureHeight({ ...shelf, levels: 5 })).toBeGreaterThan(fixtureHeight(shelf));
        expect(levelHeight('shelf', shelf.levels)).toBeLessThan(fixtureHeight(shelf));
    });

    it('puts position 1 at the inline start of the front, on the right in Arabic', () => {
        const first = slotBox(shelf, { level: 1, position: 1 });
        const last = slotBox(shelf, { level: 1, position: 12 });
        expect(first.x).toBeLessThan(last.x);
        expect(slotBox(shelf, { level: 1, position: 1 }, true).x).toBeGreaterThan(0);
        // Every box fits on the fixture.
        for (const p of [1, 6, 12]) expect(Math.abs(slotBox(shelf, { level: 1, position: p }).x) + first.w / 2).toBeLessThanOrEqual(3);
        expect(slotBox(shelf, { level: 3, position: 1 }).y).toBeGreaterThan(first.y);
    });
});

describe('finding products', () => {
    const map = {
        areas: [{ id: 1, name: 'Floor', fixtures: [
            { ...shelf, code: 'A1', slots: [{ id: 10, product_id: 7, level: 2, position: 3, low: false }, { id: 11, product_id: 7, level: 2, position: 4, low: false }, { id: 12, product_id: 8, level: 1, position: 1, low: true }] },
            { ...shelf, id: 2, code: 'B1', slots: [{ id: 13, product_id: 7, level: 1, position: 9, low: true }] },
        ] }],
        products: {
            7: { id: 7, name: 'Pepsi 330 ml', sku: 'PEP330', barcodes: ['6281100000017'], on_hand: 3, category_id: 2 },
            8: { id: 8, name: 'Water', sku: 'W5', barcodes: [], on_hand: 0, color: '#123456' },
        },
    };

    it('lists every place of a product', () => {
        expect(findLocations(map, 7).map((p) => `${p.fixture.code}/${p.slot.level}/${p.slot.position}`)).toEqual(['A1/2/3', 'A1/2/4', 'B1/1/9']);
        expect(findLocations(map, 99)).toEqual([]);
    });

    it('joins side-by-side places into one range', () => {
        const groups = groupPlaces(findLocations(map, 7));
        expect(groups.map((g) => `${g.fixture.code} ${g.level} ${g.from}-${g.to}`)).toEqual(['A1 2 3-4', 'B1 1 9-9']);
    });

    it('searches by name, SKU or barcode on the device', () => {
        expect(searchPlaced(map, 'pep').map((p) => p.id)).toEqual([7]);
        expect(searchPlaced(map, 'w5').map((p) => p.id)).toEqual([8]);
        expect(searchPlaced(map, '6281100000017').map((p) => p.id)).toEqual([7]);
        expect(searchPlaced(map, '  ')).toEqual([]);
    });

    it('lists places that need filling, emptiest first', () => {
        expect(lowSlots(map).map((x) => x.slot.id)).toEqual([12, 13]);
    });

    it('colours boxes by product, else by category', () => {
        expect(productColor(map.products[8])).toBe('#123456');
        expect(productColor(map.products[7])).toBe(productColor({ category_id: 2 }));
        expect(productColor({ id: 1, color: 'red' })).toMatch(/^#/);
    });
});

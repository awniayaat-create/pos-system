import { describe, expect, it } from 'vitest';
import { isEmptyChange, mergeCatalog } from '../../resources/js/pos/catalog-sync';

const catalog = {
    products: [{ id: 1, name: 'Tea', price: 1000 }, { id: 2, name: 'Rice', price: 2000 }, { id: 3, name: 'Soap', price: 500 }],
    categories: [{ id: 1, name: 'Food' }],
    taxes: [],
    scale: { prefixes: ['20'] },
    version: 100,
};

describe('mergeCatalog', () => {
    it('replaces changed products, drops removed ones and appends new ones in place', () => {
        const next = mergeCatalog(catalog, { version: 120, full: false, products: [{ id: 2, name: 'Rice 5kg', price: 9000 }, { id: 4, name: 'Oil', price: 3500 }], removed: [3], categories: null, taxes: null });
        expect(next.products.map((p) => p.id)).toEqual([1, 2, 4]);
        expect(next.products[1].name).toBe('Rice 5kg');
        expect(next.version).toBe(120);
        expect(next.categories).toBe(catalog.categories);
        expect(next.scale).toBe(catalog.scale);
        expect(catalog.products).toHaveLength(3); // the original is untouched
    });

    it('takes everything on a full change', () => {
        const next = mergeCatalog(catalog, { version: 200, full: true, products: [{ id: 9 }], removed: [], categories: [], taxes: [{ id: 1 }] });
        expect(next.products).toEqual([{ id: 9 }]);
        expect(next.categories).toEqual([]);
        expect(next.taxes).toEqual([{ id: 1 }]);
    });

    it('never goes back to an older version', () => {
        expect(mergeCatalog(catalog, { version: 50, full: false, products: [], removed: [], categories: null }).version).toBe(100);
    });

    it('knows an empty change', () => {
        expect(isEmptyChange({ full: false, products: [], removed: [], categories: null })).toBe(true);
        expect(isEmptyChange({ full: false, products: [], removed: [1], categories: null })).toBe(false);
    });
});

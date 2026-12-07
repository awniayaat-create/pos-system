import { describe, expect, it } from 'vitest';
import data from '../pricelist-cases.json';
import { priceFor } from '../../resources/js/pricelists';

// The same cases run in PHP (PricelistCasesTest).
describe('price list cases', () => {
    it.each(data.cases.map((c) => [c.name, c]))('%s', (_, c) => {
        expect(priceFor(data.items, c.product, c.quantity)).toBe(c.expected);
    });
    it('gives null without a rule', () => {
        expect(priceFor([], data.empty.product, '1')).toBeNull();
    });
});

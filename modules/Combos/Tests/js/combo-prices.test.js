import { describe, expect, it } from 'vitest';
import { comboUnitPrices } from '@modules/Orders/resources/js/pos/combo-prices';

describe('comboUnitPrices', () => {
    it('shares the combo price by the items own prices and adds each extra to its line', () => {
        const prices = comboUnitPrices(6000, [{ weight: 4000 }, { weight: 1500 }, { weight: 1500, extra: 500 }]);
        expect(prices.reduce((a, b) => a + b, 0)).toBe(6500);
        expect(prices[0]).toBeGreaterThan(prices[1]);
        expect(prices[2] - prices[1]).toBe(500);
    });
    it('shares equally when the items have no price', () => {
        expect(comboUnitPrices(1000, [{ weight: 0 }, { weight: 0 }, { weight: 0 }])).toEqual([334, 333, 333]);
    });
});

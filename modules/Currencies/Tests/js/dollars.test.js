import { describe, expect, it } from 'vitest';
import { dollarLine, inDollars } from '../../resources/js/pos/dollars';

const currencies = { rates: { USD: '1310' }, specs: { USD: { decimals: 2, symbol: '$' } } };
const method = { id: 9, type: 'foreign_cash', currency: 'USD' };

describe('dollars at the cashier', () => {
    it('starts at the dollars that cover the rest and follows the keypad', () => {
        const line = dollarLine({ method, remaining: 22000, isRefund: false }, currencies, 0);
        expect(line.foreign_amount).toBe(1680); // $16.80 = 22,008
        expect(line.amount).toBeGreaterThanOrEqual(22000);
        expect(line.givesChange).toBe(true);
        expect(line.fromInput('20')).toMatchObject({ foreign_amount: 2000, amount: 26200, label: '20.00 $ × 1,310' });
        expect(line.fromInput('')).toMatchObject({ foreign_amount: 0, amount: 0 });
    });

    it('needs a rate', () => {
        expect(dollarLine({ method, remaining: 1000 }, { rates: {}, specs: currencies.specs }, 0)).toBeNull();
    });

    it('shows the total in dollars', () => {
        expect(inDollars(26200, currencies, 0)).toBe('20.00 $');
        expect(inDollars(0, currencies, 0)).toBeNull();
    });
});

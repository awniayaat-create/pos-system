import { describe, expect, it } from 'vitest';
import cases from '../pricing-cases.json';
import { priceOrder } from '../../resources/js/pricing';

// The same cases run in PHP (PricingCasesTest): the cashier screen and the server must agree.
describe('pricing cases', () => {
    it.each(cases.map((c) => [c.name, c]))('%s', (_, c) => {
        expect(priceOrder(c.lines, c.order_discount_percent ?? '0', c.cash_rounding ?? 0, c.rounding_mode ?? 'nearest', c.service_percent ?? '0')).toEqual(c.expected);
    });
});

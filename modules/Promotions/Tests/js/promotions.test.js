import { describe, expect, it } from 'vitest';
import data from '../promotion-cases.json';
import { bestFor, localTime } from '../../resources/js/promotions';

// The same cases run in PHP (PromotionCasesTest).
describe('promotion cases', () => {
    it.each(data.cases.map((c) => [c.name, c]))('%s', (_, c) => {
        expect(bestFor(data.promotions, c.product, c.quantity, c.unit_price, c.local)).toEqual(c.expected);
    });
});

describe('localTime', () => {
    it('uses the shop time zone', () => {
        // 2026-12-03 14:30 UTC is 17:30 on Thursday in Baghdad (UTC+3)
        expect(localTime(new Date('2026-12-03T14:30:00Z'), 'Asia/Baghdad')).toEqual({ date: '2026-12-03', weekday: 4, minutes: 17 * 60 + 30 });
        expect(localTime(new Date('2026-12-03T22:30:00Z'), 'Asia/Baghdad')).toEqual({ date: '2026-12-04', weekday: 5, minutes: 90 });
    });
});

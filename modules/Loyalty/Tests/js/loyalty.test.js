import { describe, expect, it } from 'vitest';
import { pointsCover, pointsEarned, pointsFor } from '../../resources/js/pos/loyalty';

const rules = { enabled: true, earn_per: 1000, point_value: 10, min_redeem: 100 };

describe('loyalty points on the cashier screen', () => {
    it('earns one point per amount spent, rounding down, and takes them back on refunds', () => {
        expect(pointsEarned(25999, rules)).toBe(25);
        expect(pointsEarned(999, rules)).toBe(0);
        expect(pointsEarned(-25000, rules)).toBe(-25);
    });

    it('uses whole points, rounding up like the server', () => {
        expect(pointsFor(3000, rules)).toBe(300);
        expect(pointsFor(3005, rules)).toBe(301);
        expect(pointsFor(-3000, rules)).toBe(-300);
    });

    it('covers at most what the points are worth, and nothing under the minimum', () => {
        expect(pointsCover(450, rules, 10000)).toBe(4500);
        expect(pointsCover(450, rules, 2000)).toBe(2000);
        expect(pointsCover(99, rules, 10000)).toBe(0);
        expect(pointsCover(450, { ...rules, enabled: false }, 10000)).toBe(0);
    });
});

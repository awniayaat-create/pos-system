import { describe, expect, it } from 'vitest';
import { allocate, divRound, fromMajor, percent, roundTo, toMajor } from '../../resources/js/pos-app/engine/money';

// Mirrors tests/Unit/MoneyTest.php: the PHP and JS money helpers must agree.
describe('money', () => {
    it('converts major and minor units', () => {
        expect(fromMajor('12.50', 2)).toBe(1250);
        expect(fromMajor('12.495', 2)).toBe(1250);
        expect(fromMajor('-12.5', 2)).toBe(-1250);
        expect(fromMajor('12.5', 0)).toBe(13);
        expect(toMajor(1250, 2)).toBe('12.50');
        expect(toMajor(-5, 2)).toBe('-0.05');
        expect(toMajor(1250, 0)).toBe('1250');
        expect(() => fromMajor('12,5', 2)).toThrow();
    });

    it.each([[5, 2, 3], [-5, 2, -3], [4, 3, 1], [5, 3, 2], [-7, 2, -4], [7, -2, -4], [0, 5, 0]])('divRound(%i, %i) = %i', (n, d, expected) => {
        expect(divRound(n, d)).toBe(expected);
    });

    it('computes percentages and cash rounding', () => {
        expect(percent(10000, 15)).toBe(1500);
        expect(percent(10000, '7.5')).toBe(750);
        expect(percent(10, '7.5')).toBe(1);
        expect(roundTo(1130, 250)).toBe(1250);
        expect(roundTo(1120, 250)).toBe(1000);
    });

    it('allocates so the parts add up', () => {
        expect(allocate(100, [1, 1, 1])).toEqual([34, 33, 33]);
        expect(allocate(1000, [2, 1, 1])).toEqual([500, 250, 250]);
        for (const [amount, weights] of [[1001, [3, 7, 11]], [-999, [5, 5, 1]], [7, [1, 2, 3, 4]]]) {
            expect(allocate(amount, weights).reduce((a, b) => a + b, 0)).toBe(amount);
        }
    });
});

describe('convert (foreign banknotes)', () => {
    it('turns dollars into dinars at the day rate and back', async () => {
        const { convert, convertBack } = await import('../../resources/js/pos-app/engine/money');
        expect(convert(2000, 2, '1310', 0)).toBe(26200); // $20 at 1,310
        expect(convert(1, 2, '1310.5', 0)).toBe(13); // one cent rounds half up
        expect(convert(-500, 2, '1310', 0)).toBe(-6550);
        expect(convert(100000000, 2, '1310', 0)).toBe(1310000000); // $1M stays exact
        const cents = convertBack(22000, 0, '1310', 2);
        expect(convert(cents, 2, '1310', 0)).toBeGreaterThanOrEqual(22000);
        expect(convert(cents - 1, 2, '1310', 0)).toBeLessThan(22000);
    });
});

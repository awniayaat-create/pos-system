import { describe, expect, it } from 'vitest';
import { code128, code128Values, encode, ean13, ean8, gs1Check, scaleBarcode } from '../../resources/js/symbology';

describe('barcodes', () => {
    it('computes GS1 check digits', () => {
        expect(gs1Check('590123412345')).toBe(7); // 5901234123457
        expect(gs1Check('9638507')).toBe(4); // 96385074
        expect(gs1Check('03600029145')).toBe(2); // UPC-A 036000291452
    });

    it('encodes EAN-13 with the parity of the first digit', () => {
        const e = ean13('5901234123457');
        expect(e.modules).toHaveLength(95);
        expect(e.modules.slice(0, 3)).toBe('101');
        // first digit 5 → LGGLLG; second digit 9 in L = 0001011
        expect(e.modules.slice(3, 10)).toBe('0001011');
        // third digit 0 in G = 0100111
        expect(e.modules.slice(10, 17)).toBe('0100111');
        expect(e.modules.slice(45, 50)).toBe('01010');
        expect(ean13('5901234123458')).toBeNull(); // wrong check digit
        expect(ean13('590123412345').text).toBe('5901234123457'); // 12 digits get one
    });

    it('encodes EAN-8', () => {
        const e = ean8('96385074');
        expect(e.modules).toHaveLength(67);
    });

    it('every Code 128 symbol is 11 modules and checksums match', () => {
        const values = code128Values('PJJ123C');
        // start B, P J J, then 1 2 3 C stay in B (only 3 digits), check, stop
        expect(values[0]).toBe(104);
        expect(values.slice(1, 8)).toEqual([48, 42, 42, 17, 18, 19, 35]);
        const sum = values.slice(0, 8).reduce((s, v, k) => s + v * (k === 0 ? 1 : k), 0);
        expect(values[8]).toBe(sum % 103);
        const c = code128('PJJ123C');
        expect(c.modules).toHaveLength(11 * 9 + 13);
    });

    it('uses set C for digit runs', () => {
        expect(code128Values('123456').slice(0, 4)).toEqual([105, 12, 34, 56]);
        // SKU-00012345: B for "SKU-", C for the 8 digits
        const v = code128Values('SKU-00012345');
        expect(v[0]).toBe(104);
        expect(v[5]).toBe(99);
        expect(v.slice(6, 10)).toEqual([0, 1, 23, 45]);
        expect(code128('عربي')).toBeNull();
    });

    it('picks the symbology from the code', () => {
        expect(encode('5901234123457').kind).toBe('ean13');
        expect(encode('96385074').kind).toBe('ean8');
        expect(encode('036000291452').kind).toBe('upca');
        expect(encode('ABC-1').kind).toBe('code128');
        expect(encode('5901234123458').kind).toBe('code128'); // bad check digit: still scannable as 128
        expect(encode('5901234123457', 'code128').kind).toBe('code128');
    });

    it('makes scale barcodes', () => {
        // 21 + product 00042 + 1.250 kg
        const code = scaleBarcode('2100042', 1250);
        expect(code).toMatch(/^210004201250\d$/);
        expect(ean13(code)).not.toBeNull();
        expect(scaleBarcode('2100042', 100000)).toBeNull();
        expect(scaleBarcode(null, 5)).toBeNull();
    });
});

import { describe, expect, it } from 'vitest';
import { buildBarcodeIndex, lookupBarcode, parseScaleBarcode, validEan13 } from '../../resources/js/barcode';

describe('barcodes', () => {
    const products = [
        { id: 1, price: 750, barcodes: [{ barcode: '6281100000017', quantity: '1.000' }, { barcode: '6281100000999', quantity: '24.000' }] },
        { id: 2, price: 18000, barcodes: [{ barcode: '2000001', quantity: '1' }] },
    ];
    const index = buildBarcodeIndex(products);
    const scale = { prefixes: ['20', '21'], mode: 'weight' };

    it('checks EAN-13 check digits', () => {
        expect(validEan13('2000001012505')).toBe(true);
        expect(validEan13('2000001012509')).toBe(false);
    });

    it('finds normal and carton barcodes', () => {
        expect(lookupBarcode('6281100000017', index, scale)).toEqual({ product: products[0], quantity: '1' });
        expect(lookupBarcode('6281100000999', index, scale).quantity).toBe('24');
        expect(lookupBarcode('0000', index, scale)).toBeNull();
    });

    it('reads weight and price scale labels', () => {
        expect(parseScaleBarcode('2000001012505', ['20'])).toEqual({ code: '2000001', value: 1250 });
        expect(lookupBarcode('2000001012505', index, scale).quantity).toBe('1.250');
        // price label 9000 → half a kilo at 18000/kg
        expect(lookupBarcode('2000001090008', index, { prefixes: ['20'], mode: 'price' }).quantity).toBe('0.500');
    });
});

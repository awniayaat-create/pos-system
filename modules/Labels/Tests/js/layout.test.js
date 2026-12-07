import { describe, expect, it } from 'vitest';
import { formatItem, layoutLabel } from '../../resources/js/layout';

const fields = (on) => Object.fromEntries(['shop', 'name', 'name_alt', 'variant', 'price', 'old_price', 'usd', 'barcode', 'barcode_text', 'sku', 'unit', 'date', 'text', 'category'].map((k) => [k, on.includes(k)]));
const money = (v) => `${v.toLocaleString('en')} IQD`;
const moneyPlain = (v) => v.toLocaleString('en');

describe('label layout', () => {
    const product = { id: 1, name: 'بيبسي 330 مل', name_alt: 'Pepsi 330ml', price: 750, uom: 'unit', barcode: '5901234123457', sku: 'PEP-330', variant: '' };

    it('stacks the standard sticker inside the label', () => {
        const design = { layout: 'standard', fields: fields(['shop', 'name', 'price', 'barcode', 'barcode_text']), symbology: 'auto', font: 1 };
        const item = formatItem(product, {}, { money, moneyPlain, shop: 'أسواق النخيل' }, design);
        const els = layoutLabel({ width_mm: 40, height_mm: 30, design }, item);
        expect(els.map((e) => e.field)).toEqual(['shop', 'name', 'price', 'barcode']);
        const bottom = Math.max(...els.map((e) => e.y + e.h));
        expect(bottom).toBeLessThanOrEqual(30 - 1.8 + 1e-9); // padding 6% of 30
        expect(bottom).toBeGreaterThan(30 - 1.8 - 0.5);
        expect(els.find((e) => e.field === 'price').text).toBe('750 IQD');
        expect(els.find((e) => e.type === 'barcode')).toMatchObject({ code: '5901234123457', showText: true });
    });

    it('skips empty fields and gives their room to the rest', () => {
        const design = { layout: 'small', fields: fields(['name', 'price', 'barcode']), font: 1 };
        const els = layoutLabel({ width_mm: 30, height_mm: 20, design }, formatItem({ ...product, barcode: null }, {}, { money, moneyPlain }, design));
        expect(els.map((e) => e.field)).toEqual(['name', 'price']);
        // the two rows share the whole height (less a little air between them)
        expect(els[1].y + els[1].h - els[0].y).toBeGreaterThan(20 - 2.4 - 1);
    });

    it('puts the shelf price on the left in Arabic', () => {
        const design = { layout: 'shelf', fields: fields(['name', 'price', 'old_price', 'usd', 'barcode']), border: true, font: 1 };
        const item = formatItem(product, { old_price: 1000 }, { money, moneyPlain, usd: { rate: '1310' } }, design);
        const els = layoutLabel({ width_mm: 70, height_mm: 42.4, design }, item);
        const name = els.find((e) => e.field === 'name');
        const price = els.find((e) => e.field === 'price');
        expect(name.x).toBeGreaterThan(price.x);
        expect(els.find((e) => e.field === 'old_price')).toMatchObject({ strike: true, text: '1,000 IQD' });
        expect(els.find((e) => e.field === 'usd').text).toBe('$0.57');
        expect(els[0].type).toBe('rect');
    });

    it('weighed goods show weight × price per kg and the total', () => {
        const design = { layout: 'weighed', fields: fields(['name', 'price', 'barcode', 'date']), date_label: 'Packed on', font: 1 };
        const meat = { ...product, name: 'لحم غنم', weighable: true, price: 18000, uom: 'kg' };
        const item = formatItem(meat, { grams: 1250, date: '2026-12-07', scale_barcode: '2100042012507' }, { money, moneyPlain, t: (s) => (s === 'Packed on' ? 'تاريخ التعبئة' : s) }, design);
        expect(item.price).toBe('22,500 IQD');
        expect(item.unit).toBe('1.250 kg × 18,000');
        expect(item.barcode).toBe('2100042012507');
        const els = layoutLabel({ width_mm: 60, height_mm: 40, design }, item);
        expect(els.find((e) => e.field === 'unit')).toBeTruthy();
        expect(els.find((e) => e.field === 'date').text).toBe('تاريخ التعبئة 07/12/2026');
    });

    it('QR codes are square and centred', () => {
        const design = { layout: 'small', fields: fields(['barcode']), symbology: 'qr', font: 1 };
        const [qr] = layoutLabel({ width_mm: 30, height_mm: 20, design }, formatItem(product, {}, { money, moneyPlain }, design));
        expect(qr.type).toBe('qr');
        expect(qr.w).toBe(qr.h);
    });
});

import { fitText } from '../../resources/js/paint';

describe('fitting text', () => {
    const measure = (text, size) => text.length * size * 0.5;
    it('wraps words onto the allowed lines', () => {
        expect(fitText(measure, 'aaaa bbbb cccc', 20, 4, 2)).toEqual({ size: 4, lines: ['aaaa bbbb', 'cccc'] });
    });
    it('shrinks before it cuts, and ends cut text with an ellipsis', () => {
        const one = fitText(measure, 'abcdefghij', 20, 5, 1);
        expect(one.lines).toEqual(['abcdefghij']);
        expect(one.size).toBeLessThan(5);
        const cut = fitText(measure, 'a very long product name that never fits', 10, 4, 1);
        expect(cut.lines).toHaveLength(1);
        expect(cut.lines[0].endsWith('…')).toBe(true);
        expect(measure(cut.lines[0], cut.size)).toBeLessThanOrEqual(10);
    });
});

import { sheetPositions } from '../../resources/js/output';

describe('sheets', () => {
    const a4_65 = { columns: 5, rows: 13, width_mm: 38.1, height_mm: 21.2, margin_top_mm: 10.7, margin_start_mm: 4.7, spacing_x_mm: 2.5, spacing_y_mm: 0 };
    it('fills a sheet row by row and starts a new page', () => {
        const pos = sheetPositions(a4_65, 67);
        expect(pos[0]).toEqual({ page: 0, x: 4.7, y: 10.7 });
        expect(pos[1].x).toBeCloseTo(4.7 + 40.6, 5);
        expect(pos[5]).toMatchObject({ page: 0, x: 4.7 });
        expect(pos[5].y).toBeCloseTo(31.9, 5);
        expect(pos[65]).toEqual({ page: 1, x: 4.7, y: 10.7 });
    });
    it('skips stickers already used on the first sheet', () => {
        const pos = sheetPositions(a4_65, 2, 7);
        expect(pos[0].y).toBeCloseTo(31.9, 5); // second row
        expect(pos[0].x).toBeCloseTo(4.7 + 2 * 40.6, 5);
    });
});

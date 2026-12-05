import { describe, expect, it, vi } from 'vitest';
import { layoutReceipt } from '../../resources/js/raster';
import { createBridge } from '../../resources/js/bridge';

const receipt = {
    width: '80', dir: 'rtl', show_taxes: true, show_qr: true,
    currency: { decimals: 0, symbol: 'د.ع' },
    company: { name: 'متجر نقطة', phone: '0770', address: null, tax_id: null },
    header: null, footer: 'شكراً لزيارتكم',
    number: 'C01-0001-0007', date: '05/12/2026, 14:27', cashier: 'علي', customer: null,
    is_refund: false, refund_of: null, copy: false,
    lines: [{ name: 'بيبسي', quantity: '2', unit_price: 750, discount: 0, total: 1500 }, { name: 'رز', quantity: '1', unit_price: 2000, discount: 200, total: 1800 }],
    subtotal: 3300, tax: 0, taxes: [], discount: 200, rounding: 0, total: 3300,
    payments: [{ name: 'نقد', amount: 3300, tendered: 5000 }], change: 1700,
};

describe('layoutReceipt', () => {
    it('lays out a receipt top to bottom', () => {
        const ops = layoutReceipt(receipt, { total: 'الإجمالي', change: 'الباقي' });
        const texts = ops.map((o) => o.text ?? `${o.start ?? ''}|${o.end ?? ''}|${o.type}`);
        expect(ops[0]).toMatchObject({ type: 'text', text: 'متجر نقطة', bold: true });
        expect(texts).toContain('2 × 750|1,500|row');
        expect(texts).toContain('الإجمالي|3,300 د.ع|row');
        expect(texts).toContain('الباقي|1,700|row');
        expect(texts).toContain('نقد|5,000|row');
        expect(ops.filter((o) => o.type === 'qr')).toEqual([{ type: 'qr', text: 'C01-0001-0007' }]);
        expect(ops.at(-1).type).toBe('feed');
        expect(ops.filter((o) => o.type === 'rule')).toHaveLength(2);
    });

    it('marks copies and refunds', () => {
        const ops = layoutReceipt({ ...receipt, copy: true, is_refund: true, refund_of: 'C01-0001-0001', show_qr: false });
        const texts = ops.filter((o) => o.type === 'text').map((o) => o.text);
        expect(texts).toContain('*** COPY ***');
        expect(texts).toContain('REFUND · C01-0001-0001');
        expect(ops.some((o) => o.type === 'qr')).toBe(false);
    });
});

describe('createBridge', () => {
    it('talks JSON to the bridge with its token', async () => {
        const fetchImpl = vi.fn(async () => ({ ok: true, json: async () => ({ grams: 1250, stable: true }) }));
        const bridge = createBridge('http://127.0.0.1:9100/', { fetchImpl, token: 'abc' });
        expect(await bridge.readScale()).toEqual({ grams: 1250, stable: true });
        const [url, init] = fetchImpl.mock.calls[0];
        expect(url).toBe('http://127.0.0.1:9100/scale');
        expect(init.method).toBe('GET');
        expect(init.headers['X-Bridge-Token']).toBe('abc');

        await bridge.openDrawer();
        expect(fetchImpl.mock.calls[1][0]).toBe('http://127.0.0.1:9100/drawer');
        expect(fetchImpl.mock.calls[1][1].method).toBe('POST');
    });

    it('reports the bridge error', async () => {
        const bridge = createBridge('http://x', { fetchImpl: async () => ({ ok: false, status: 503, json: async () => ({ error: 'printer offline' }) }) });
        await expect(bridge.openDrawer()).rejects.toThrow('printer offline');
    });
});

import { layoutReceipt, paintReceipt, PAPER_DOTS } from './raster';

/**
 * The hardware bridge: a small program on the cashier computer
 * (hardware-bridge/, Rust) that prints receipts, opens the cash drawer and
 * reads the scale. When it answers, window.posBridge is set and printing
 * goes through it; otherwise the browser's print dialog is used.
 */
export function createBridge(baseUrl, { fetchImpl = (...a) => fetch(...a), token = null } = {}) {
    const url = (path) => `${baseUrl.replace(/\/$/, '')}${path}`;
    const headers = { 'Content-Type': 'application/json', ...(token ? { 'X-Bridge-Token': token } : {}) };
    const call = async (path, body, timeout = 8000) => {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), timeout);
        try {
            const res = await fetchImpl(url(path), { method: body === undefined ? 'GET' : 'POST', headers, body: body === undefined ? undefined : JSON.stringify(body), signal: controller.signal });
            if (!res.ok) throw new Error((await res.json().catch(() => ({}))).error ?? `HTTP ${res.status}`);
            return await res.json();
        } finally {
            clearTimeout(timer);
        }
    };

    return {
        status: () => call('/status', undefined, 1500),

        /** Draws the receipt and sends the picture. Returns true when printed. */
        async printReceipt(receipt, labels = {}, { openDrawer = false } = {}) {
            const canvas = paintReceipt(layoutReceipt(receipt, labels), { dots: PAPER_DOTS[receipt.width] ?? PAPER_DOTS[80], dir: receipt.dir ?? 'rtl' });
            const image = canvas.toDataURL('image/png').split(',')[1];
            await call('/print', { image, cut: true, open_drawer: openDrawer });
            return true;
        },

        /** Paints drawing steps (layoutReceipt or a kitchen ticket) and sends them to a named printer. */
        async printOps(ops, { printer = null, width = 80, dir = 'rtl' } = {}) {
            const canvas = paintReceipt(ops, { dots: PAPER_DOTS[width] ?? PAPER_DOTS[80], dir });
            await call('/print', { image: canvas.toDataURL('image/png').split(',')[1], cut: true, printer });
            return true;
        },

        /** A label picture (canvas) to a label printer (TSPL) or a receipt printer's roll. */
        async printLabel(canvas, { printer = null, widthMm, heightMm, gapMm = 2, copies = 1 } = {}) {
            await call('/label', { image: canvas.toDataURL('image/png').split(',')[1], width_mm: widthMm, height_mm: heightMm, gap_mm: gapMm, copies, printer }, 20000);
            return true;
        },

        openDrawer: () => call('/drawer', {}),

        /** { grams, stable } */
        readScale: () => call('/scale', undefined, 3000),
    };
}

/** Looks for the bridge and installs window.posBridge when it answers. */
export async function connectBridge(baseUrl, options = {}) {
    if (!baseUrl) return null;
    const bridge = createBridge(baseUrl, options);
    try {
        const info = await bridge.status();
        window.posBridge = {
            info,
            printReceipt: async (receipt, labels) => {
                try {
                    return await bridge.printReceipt(receipt, labels, { openDrawer: !!receipt.open_drawer });
                } catch (e) {
                    window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'error', message: `${e.message}` } }));
                    return false; // fall back to the browser
                }
            },
            openDrawer: bridge.openDrawer,
            readScale: bridge.readScale,
            printOps: bridge.printOps,
        };
        window.dispatchEvent(new CustomEvent('pos-bridge', { detail: info }));
        return info;
    } catch {
        window.posBridge = null;
        return null;
    }
}

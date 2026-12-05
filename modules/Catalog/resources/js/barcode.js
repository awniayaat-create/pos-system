// Scale (in-store) EAN-13 barcodes — the JS twin of Modules\Catalog\Support\ScaleBarcode.
// PP CCCCC VVVVV K: prefix, product code (stored as PP+CCCCC), weight in grams or price, check digit.

export function validEan13(code) {
    if (!/^\d{13}$/.test(code)) return false;
    let sum = 0;
    for (let i = 0; i < 12; i++) sum += Number(code[i]) * (i % 2 === 0 ? 1 : 3);
    return (10 - (sum % 10)) % 10 === Number(code[12]);
}

/** @returns {{code: string, value: number} | null} */
export function parseScaleBarcode(code, prefixes = []) {
    if (!/^\d{13}$/.test(code) || !prefixes.includes(code.slice(0, 2)) || !validEan13(code)) return null;
    return { code: code.slice(0, 7), value: Number(code.slice(7, 12)) };
}

/**
 * Finds what a scanned code sells, from the catalog loaded on the cashier screen.
 * @returns {{product: object, quantity: string} | null}
 */
export function lookupBarcode(code, index, scale) {
    const hit = index.get(code);
    if (hit) return { product: hit.product, quantity: hit.quantity };

    const parsed = parseScaleBarcode(code, scale?.prefixes ?? []);
    const product = parsed && index.get(parsed.code)?.product;
    if (!product) return null;
    if (scale.mode === 'price') {
        // The label carries the price: sell the quantity that costs that much.
        return { product, quantity: product.price ? (parsed.value / product.price).toFixed(3) : '1' };
    }
    return { product, quantity: (parsed.value / 1000).toFixed(3) };
}

/** barcode → { product, quantity } for every barcode of every product. */
export function buildBarcodeIndex(products) {
    const index = new Map();
    for (const product of products) {
        for (const b of product.barcodes ?? []) index.set(b.barcode, { product, quantity: String(parseFloat(b.quantity)) });
    }
    return index;
}

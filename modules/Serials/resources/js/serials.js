import { reactive } from 'vue';

/** Serial numbers on the cashier screen: which products need one, and the line being filled. */
export const serials = reactive({ products: {}, asking: null });

export const isTracked = (line) => line && Object.prototype.hasOwnProperty.call(serials.products, line.product_id);

/** How many serials the line still needs (one per unit, whole units only). */
export function missing(line) {
    if (!isTracked(line)) return 0;
    const units = Math.abs(Math.round(parseFloat(line.quantity) || 0));
    return Math.max(0, units - (line.serials?.length ?? 0));
}

/** The warranty end for a sale today (yyyy-mm-dd), or null when the product has none. */
export function warrantyUntil(productId, today = new Date()) {
    const months = Number(serials.products[productId] ?? 0);
    if (!months) return null;
    const d = new Date(today.getFullYear(), today.getMonth(), today.getDate());
    const day = d.getDate();
    d.setDate(1);
    d.setMonth(d.getMonth() + months);
    const last = new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate();
    d.setDate(Math.min(day, last)); // 31 Jan + 1 month = 28/29 Feb, as on the server
    const pad = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

/** Adds a serial to a line; false when it is empty or already on the order. */
export function addSerial(order, line, value) {
    const serial = String(value ?? '').trim();
    if (!serial || serial.length > 64) return false;
    if (order.lines.some((l) => l.product_id === line.product_id && (l.serials ?? []).includes(serial))) return false;
    line.serials = [...(line.serials ?? []), serial];
    if (!order.refund_of) line.warranty = warrantyUntil(line.product_id);
    return true;
}

/** Stops the payment while a line is missing serials, and opens the first such line. */
export function payCheck(order) {
    const line = order?.lines.find((l) => parseFloat(l.quantity) > 0 && missing(l) > 0);
    if (!line) return false;
    serials.asking = line.key;
    return true;
}

/**
 * A kitchen ticket as drawing steps for the receipt painter (Receipts/raster.js):
 * big table name, number and time, then the items with their options and notes.
 * Items taken back print as VOID so the cook stops making them.
 */
export function kitchenOps(kt, labels = {}) {
    const L = (key, fallback) => labels[key] ?? fallback;
    const ops = [];
    const text = (value, opts = {}) => value && ops.push({ type: 'text', text: String(value), align: 'center', size: 1, bold: false, ...opts });
    const time = new Date(kt.created_at ?? Date.now()).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });

    text(kt.table ?? L('takeaway', 'Takeaway'), { size: 1.8, bold: true });
    if (kt.station) text(kt.station, { size: 1.1 });
    ops.push({ type: 'row', start: `#${kt.number}`, end: `⁦${time}⁩`, size: 1, bold: true });
    if (kt.waiter) text(kt.waiter, { size: 0.9 });
    ops.push({ type: 'rule' });
    for (const item of kt.items) {
        const qty = Math.abs(Number(item.quantity));
        const name = `${parseFloat(qty.toFixed(3))} × ${item.name}`;
        text(item.void ? `${L('void', 'VOID')}: ${name}` : name, { align: 'start', size: 1.3, bold: true });
        if (item.options?.length) text(item.options.join('، '), { align: 'start', size: 1.05 });
        if (item.note) text(`» ${item.note}`, { align: 'start', size: 1.05 });
    }
    ops.push({ type: 'rule' });
    ops.push({ type: 'feed' });
    return ops;
}

/** Sends kitchen tickets to their station printers through the bridge (stations without a printer only show on the display). */
export async function printKitchenTickets(tickets, labels = {}, width = 80) {
    if (!window.posBridge?.printOps) return 0;
    let printed = 0;
    for (const kt of tickets) {
        if (!kt.printer) continue;
        try {
            await window.posBridge.printOps(kitchenOps(kt, labels), { printer: kt.printer, width: Number(width) || 80 });
            printed++;
        } catch (e) {
            window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'error', message: `${kt.station ?? ''}: ${e.message}` } }));
        }
    }
    return printed;
}

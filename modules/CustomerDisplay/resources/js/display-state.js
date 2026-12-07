/**
 * What the customer sees of the current order: names, quantities and line
 * totals, and the order's totals. Built from the cashier screen's store.
 */
export function displayState(order, priced) {
    if (!order || !order.lines?.length || !priced) return { status: 'idle', lines: [] };
    return {
        status: 'order',
        lines: order.lines.map((l, i) => ({
            name: String(l.name).slice(0, 200),
            quantity: String(parseFloat(l.quantity)),
            total: priced.lines[i]?.total ?? 0,
            note: [l.combo?.name, (l.options ?? []).map((o) => o.name).join('، ')].filter(Boolean).join(' · ').slice(0, 200) || null,
        })),
        discount: priced.discount || 0,
        service: priced.service || 0,
        tax: priced.tax || 0,
        tip: order.tip || 0,
        total: priced.total + (order.refund_of ? 0 : order.tip || 0),
        order_type: order.order_type ?? null,
        customer: order.customer?.name ?? null,
    };
}

export function paidState(done) {
    return { status: 'paid', lines: [], total: done.total + (done.tip || 0), change: done.change || 0, tip: done.tip || 0 };
}

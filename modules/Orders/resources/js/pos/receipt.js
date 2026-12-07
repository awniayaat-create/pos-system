import { zatcaQr } from '@/zatca';

// Builds the plain receipt object that modules/Receipts/resources/js/Receipt.vue prints.

/**
 * @param {object} order  { number, is_refund, refund_of, lines[{name, quantity, unit_price, discount, total, note}],
 *                          subtotal, tax, discount, rounding, total, payments[{name, amount, tendered}], change, taxes, ordered_at, cashier }
 * @param {object} ctx    { settings, currency, locale, dir, copy }
 */
export function buildReceipt(order, ctx) {
    const { settings } = ctx;
    const taxes = {};
    for (const line of order.lines) {
        for (const t of line.taxes ?? []) {
            const key = t.id ?? t.name;
            taxes[key] ??= { name: t.name ?? ctx.taxNames?.[t.id] ?? '', amount: 0 };
            taxes[key].amount += t.amount;
        }
    }

    return {
        width: settings.receipt.width,
        show_taxes: settings.receipt.show_taxes,
        show_qr: settings.receipt.show_qr,
        dir: ctx.dir,
        currency: ctx.currency,
        company: settings.company,
        header: ctx.config.receipt_header,
        footer: ctx.config.receipt_footer,
        uid: order.uid ?? order.client_uuid ?? null,
        customer_phone: order.customer_phone ?? null,
        number: order.number,
        date: new Date(order.ordered_at ?? Date.now()).toLocaleString('en-GB'),
        cashier: order.cashier,
        customer: order.customer ?? null,
        is_refund: order.is_refund,
        refund_of: order.refund_of ?? null,
        copy: !!ctx.copy,
        lines: order.lines.map((l) => ({ name: l.name, quantity: l.quantity, unit_price: l.unit_price, discount: l.discount, total: l.total, note: [l.combo?.name, (l.options ?? []).map((o) => o.name).join('، '), l.promotion_name, l.note].filter(Boolean).join(' · '), serials: l.serials ?? [], warranty: l.warranty ?? null })),
        order_type: order.order_type ?? null,
        // Saudi simplified tax invoice: the QR carries seller, VAT number, time, total and VAT (ZATCA phase 1).
        zatca: settings.receipt.zatca_qr ? zatcaQr(settings.company?.name, settings.company?.tax_id, new Date(order.ordered_at ?? Date.now()), order.total, order.tax ?? 0, ctx.currency?.decimals ?? 0) : null,
        service: order.service ?? 0,
        tip: order.tip ?? 0,
        subtotal: order.subtotal,
        tax: order.tax,
        taxes: Object.values(taxes).filter((t) => t.amount),
        discount: order.discount,
        rounding: order.rounding,
        total: order.total,
        payments: order.payments,
        change: order.change,
        blocks: ctx.blocks ?? [],
        // The bridge opens the drawer with the receipt when cash was taken (not on reprints).
        open_drawer: !ctx.copy && !!order.open_drawer,
    };
}

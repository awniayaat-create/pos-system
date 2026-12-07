import qrcode from 'qrcode-generator';
import { formatMoney } from '@/pos-app/engine/money';

/**
 * Receipts for thermal printers, drawn as a picture. Printers cannot shape
 * Arabic text themselves; the browser can, so the browser draws the receipt
 * on a canvas and the hardware bridge only sends the dots to the printer.
 *
 * layoutReceipt() turns a receipt into simple drawing steps (pure, tested);
 * paintReceipt() draws them on a canvas of the printer's width.
 */

/** Printable dots across the paper at 203 dpi. */
export const PAPER_DOTS = { 80: 576, 58: 384 };

export function layoutReceipt(r, labels = {}) {
    const L = (key, fallback) => labels[key] ?? fallback;
    const m = (v) => formatMoney(v, r.currency.decimals, '', 'en');
    const qty = (q) => String(parseFloat(q));
    const ops = [];
    const text = (value, opts = {}) => value && ops.push({ type: 'text', text: String(value), align: 'center', size: 1, bold: false, ...opts });
    const row = (start, end, opts = {}) => ops.push({ type: 'row', start: String(start), end: String(end), size: 1, bold: false, ...opts });
    const rule = () => ops.push({ type: 'rule' });

    text(r.company.name, { size: 1.4, bold: true });
    text(r.company.address);
    if (r.company.phone) text(`\u2066${r.company.phone}\u2069`);
    if (r.company.tax_id) text(`${L('tax_id', 'Tax no.')} ${r.company.tax_id}`);
    for (const lineOfText of String(r.header ?? '').split('\n')) text(lineOfText);
    if (r.copy) text(`*** ${L('copy', 'COPY')} ***`, { bold: true });
    if (r.is_refund) text(`${L('refund', 'REFUND')}${r.refund_of ? ` · ${r.refund_of}` : ''}`, { bold: true });
    // Dates and phone numbers read left to right even on an Arabic receipt (LRI … PDI).
    row(r.number, `\u2066${r.date}\u2069`, { size: 0.9 });
    row(`${L('cashier', 'Cashier')}: ${r.cashier}`, r.customer ?? '', { size: 0.9 });
    if (r.order_type) text(r.order_type, { bold: true });
    rule();

    for (const line of r.lines) {
        text(line.name, { align: 'start', bold: true });
        row(`${qty(line.quantity)} × ${m(line.unit_price)}`, m(line.total));
        if (line.discount) text(`${L('discount', 'Discount')} −${m(line.discount)}`, { align: 'start', size: 0.9 });
        if (line.note) text(line.note, { align: 'start', size: 0.9 });
        for (const serial of line.serials ?? []) text(`${L('serial', 'S/N')} \u2066${serial}\u2069`, { align: 'start', size: 0.9 });
        if (line.warranty) text(`${L('warranty', 'Warranty until')} \u2066${line.warranty}\u2069`, { align: 'start', size: 0.9 });
    }
    rule();

    if (r.show_taxes && r.tax) row(L('subtotal', 'Subtotal'), m(r.subtotal));
    if (r.show_taxes) for (const t of r.taxes ?? []) row(t.name, m(t.amount), { size: 0.9 });
    if (r.discount) row(L('discounts', 'Discounts'), `−${m(r.discount)}`, { size: 0.9 });
    if (r.service) row(L('service', 'Service'), m(r.service), { size: 0.9 });
    if (r.rounding) row(L('rounding', 'Rounding'), m(r.rounding), { size: 0.9 });
    row(L('total', 'TOTAL'), `${m(r.total)} ${r.currency.symbol ?? ''}`.trim(), { size: 1.3, bold: true });
    for (const p of r.payments ?? []) row(p.name, m(p.tendered ?? p.amount));
    if (r.tip) row(L('tip', 'Tip'), m(r.tip));
    if (r.change) row(L('change', 'Change'), m(r.change), { bold: true });
    for (const block of r.blocks ?? []) text(block, { size: 0.9 });
    if (r.zatca || r.show_qr) ops.push({ type: 'qr', text: r.zatca ?? String(r.number) });
    for (const lineOfText of String(r.footer ?? '').split('\n')) text(lineOfText);
    ops.push({ type: 'feed' });
    return ops;
}

/**
 * Draws the steps on a canvas `dots` wide. Needs a browser (or a canvas
 * implementation): text shaping and bidi come from the platform.
 */
export function paintReceipt(ops, { dots = PAPER_DOTS[80], dir = 'rtl', font = "'IBM Plex Sans Arabic', 'Inter', sans-serif", base = 24, canvas = document.createElement('canvas') } = {}) {
    const pad = 8;
    const inner = dots - pad * 2;
    const ctx = canvas.getContext('2d');
    const setFont = (op) => (ctx.font = `${op.bold ? 700 : 400} ${Math.round(base * (op.size ?? 1))}px ${font}`);
    const lineHeight = (op) => Math.round(base * (op.size ?? 1) * 1.35);
    const rtl = dir === 'rtl';
    const startX = rtl ? dots - pad : pad;
    const endX = rtl ? pad : dots - pad;

    // Break long text into lines that fit.
    const wrap = (value, width) => {
        const words = value.split(/\s+/);
        const lines = [];
        let current = '';
        for (const word of words) {
            const next = current ? `${current} ${word}` : word;
            if (current && ctx.measureText(next).width > width) {
                lines.push(current);
                current = word;
            } else current = next;
        }
        if (current) lines.push(current);
        return lines.length ? lines : [''];
    };

    // First pass: measure the height. Second: draw.
    const steps = [];
    let height = pad;
    for (const op of ops) {
        if (op.type === 'text') {
            setFont(op);
            for (const t of wrap(op.text, inner)) {
                steps.push({ ...op, text: t, y: height });
                height += lineHeight(op);
            }
        } else if (op.type === 'row') {
            setFont(op);
            const endWidth = ctx.measureText(op.end).width;
            const lines = wrap(op.start, Math.max(40, inner - endWidth - 12));
            lines.forEach((t, i) => steps.push({ ...op, start: t, end: i === lines.length - 1 ? op.end : '', y: height + i * lineHeight(op) }));
            height += lines.length * lineHeight(op);
        } else if (op.type === 'rule') {
            steps.push({ ...op, y: height + 6 });
            height += 14;
        } else if (op.type === 'qr') {
            const qr = qrcode(0, 'M');
            qr.addData(op.text);
            qr.make();
            const cells = qr.getModuleCount();
            const cell = Math.max(3, Math.floor(160 / cells));
            steps.push({ ...op, qr, cells, cell, y: height + 8 });
            height += cells * cell + 16;
        } else if (op.type === 'feed') {
            height += base * 2;
        }
    }

    canvas.width = dots;
    canvas.height = Math.ceil(height);
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.fillStyle = '#000';
    ctx.textBaseline = 'top';
    ctx.direction = dir;

    for (const s of steps) {
        if (s.type === 'text') {
            setFont(s);
            ctx.direction = s.ltr ? 'ltr' : dir;
            ctx.textAlign = s.align === 'center' ? 'center' : 'start';
            ctx.fillText(s.text, s.align === 'center' ? dots / 2 : startX, s.y);
            ctx.direction = dir;
        } else if (s.type === 'row') {
            setFont(s);
            ctx.textAlign = 'start';
            ctx.fillText(s.start, startX, s.y);
            ctx.textAlign = 'end';
            ctx.fillText(s.end, endX, s.y);
        } else if (s.type === 'rule') {
            for (let x = pad; x < dots - pad; x += 10) ctx.fillRect(x, s.y, 6, 2);
        } else if (s.type === 'qr') {
            const left = Math.round((dots - s.cells * s.cell) / 2);
            for (let r = 0; r < s.cells; r++) {
                for (let c = 0; c < s.cells; c++) if (s.qr.isDark(r, c)) ctx.fillRect(left + c * s.cell, s.y + r * s.cell, s.cell, s.cell);
            }
        }
    }
    return canvas;
}

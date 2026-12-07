/**
 * What goes where on one label, in millimetres. Pure (tested); paint.js draws it.
 *
 * layoutLabel(template, item, ctx) → [{ type: 'text'|'barcode'|'qr'|'rect', x, y, w, h, ... }]
 *   template: { width_mm, height_mm, design }   (design: Labels\Support\LabelDesign)
 *   item: { name, name_alt, variant, price, old_price, usd, barcode, sku, unit, date, category, shop, text }
 *         all already formatted as text (formatItem below does that)
 */

// Rows per layout, top to bottom: field, share of the height, lines, bold.
const ROWS = {
    standard: [['shop', 0.11, 1], ['name', 0.24, 2, true], ['variant', 0.1, 1], ['price', 0.22, 1, true], ['barcode', 0.33], ['text', 0.09, 1]],
    price: [['name', 0.2, 1, true], ['old_price', 0.1, 1], ['price', 0.36, 1, true], ['barcode', 0.3], ['text', 0.08, 1]],
    small: [['name', 0.27, 1, true], ['price', 0.3, 1, true], ['barcode', 0.43]],
    weighed: [['shop', 0.1, 1], ['name', 0.18, 1, true], ['unit', 0.11, 1], ['price', 0.2, 1, true], ['barcode', 0.29], ['date', 0.1, 1], ['text', 0.08, 1]],
    tag: [['shop', 0.08, 1, true], ['name', 0.15, 2, true], ['variant', 0.08, 1], ['category', 0.06, 1], ['old_price', 0.07, 1], ['price', 0.16, 1, true], ['barcode', 0.24], ['sku', 0.06, 1], ['text', 0.06, 1]],
};
// Shelf edge: details on the start side, the price large on the end side.
const SHELF_START = [['name', 0.36, 2, true], ['name_alt', 0.16, 1], ['variant', 0.12, 1], ['barcode', 0.36]];
const SHELF_END = [['old_price', 0.18, 1], ['price', 0.44, 1, true], ['usd', 0.16, 1], ['unit', 0.11, 1], ['sku', 0.11, 1]];

/** Fields drawn inside another row rather than on their own. */
const BARCODE_FIELDS = new Set(['barcode']);

function present(key, item, design) {
    const on = design.fields?.[key];
    if (key === 'barcode') return on && !!item.barcode;
    if (key === 'old_price') return on && !!item.old_price;
    if (key === 'unit') return (on || !!item.weighed) && !!item.unit;
    if (key === 'date') return on && !!item.date;
    if (key === 'shop') return on && !!item.shop;
    return on && !!item[key];
}

function stack(rows, item, design, box, align, rtl = true) {
    const kept = rows.filter(([key]) => present(key, item, design));
    const total = kept.reduce((s, r) => s + r[1], 0) || 1;
    const out = [];
    let y = box.y;
    for (const [key, share, lines = 1, bold = false] of kept) {
        const h = (box.h * share) / total;
        if (BARCODE_FIELDS.has(key)) {
            out.push(barcodeElement(item, design, { x: box.x, y, w: box.w, h }));
        } else {
            // A little air between rows so a big price never touches the name.
            const gap = Math.min(0.5, h * 0.08);
            const size = Math.min(((h - gap) / lines) * 0.78 * (design.font ?? 1), ((h - gap) / lines) * 0.92);
            out.push({
                type: 'text', field: key, x: box.x, y: y + gap / 2, w: box.w, h: h - gap, text: textFor(key, item, design),
                size, lines, bold, align, rtl, strike: key === 'old_price',
                // Prices shrink as far as needed rather than lose digits.
                minScale: ['price', 'old_price', 'usd'].includes(key) ? 0.3 : 0.55,
            });
        }
        y += h;
    }
    return out;
}

function textFor(key, item, design) {
    if (key === 'date') return `${item.date_label ?? design.date_label ?? ''} ${item.date}`.trim();
    if (key === 'variant' && item.unit && !design.fields?.unit) return item.variant;
    return String(item[key]);
}

function barcodeElement(item, design, box) {
    if (design.symbology === 'qr') {
        const size = Math.min(box.w, box.h) * 0.96;
        return { type: 'qr', field: 'barcode', x: box.x + (box.w - size) / 2, y: box.y + (box.h - size) / 2, w: size, h: size, text: item.barcode };
    }
    return { type: 'barcode', field: 'barcode', ...box, code: item.barcode, kind: design.symbology ?? 'auto', showText: !!design.fields?.barcode_text };
}

export function layoutLabel(template, item, ctx = {}) {
    const design = template.design ?? {};
    const W = Number(template.width_mm);
    const H = Number(template.height_mm);
    const pad = Math.min(2.5, Math.max(1, Math.min(W, H) * 0.06));
    const box = { x: pad, y: pad, w: W - pad * 2, h: H - pad * 2 };
    const els = [];
    if (design.border) els.push({ type: 'rect', x: 0.4, y: 0.4, w: W - 0.8, h: H - 0.8, radius: Math.min(2, H * 0.06) });

    if (design.layout === 'shelf') {
        const split = box.w * 0.58;
        const gap = Math.min(2, box.w * 0.03);
        const rtl = ctx.rtl !== false;
        els.push(...stack(SHELF_START, item, design, { ...box, w: split - gap }, 'start', rtl));
        els.push(...stack(SHELF_END, item, design, { ...box, x: box.x + split, w: box.w - split }, 'center', rtl));
        if (design.border) els.push({ type: 'line', x: box.x + split - gap / 2, y: box.y, w: 0, h: box.h });
        return ctx.rtl === false ? els : mirror(els, W);
    }
    els.push(...stack(ROWS[design.layout] ?? ROWS.standard, item, design, box, 'center', ctx.rtl !== false));
    return els;
}

/** Arabic shelf labels read right to left: the start column goes on the right. */
function mirror(els, W) {
    return els.map((e) => (e.type === 'rect' ? e : { ...e, x: W - e.x - e.w }));
}

/**
 * Turns a product row (and its print options) into the texts a label shows.
 * ctx: { money(minor) → '15,000 د.ع', moneyPlain(minor) → '15,000', usd: {rate, decimals}, shop, t, uom(code) }
 */
export function formatItem(product, row = {}, ctx = {}, design = {}) {
    const t = ctx.t ?? ((s) => s);
    const fmt = (v) => (design.currency === false ? ctx.moneyPlain : ctx.money)(v);
    const item = {
        name: product.name,
        name_alt: product.name_alt ?? '',
        variant: product.variant ?? '',
        sku: product.sku ?? '',
        category: product.category ?? '',
        shop: ctx.shop ?? '',
        text: design.text ?? '',
        date: row.date ? formatDate(row.date) : '',
        date_label: design.date_label ? t(design.date_label) : '',
        barcode: product.barcode ?? '',
        price: fmt(row.price ?? product.price),
        old_price: row.old_price ? fmt(row.old_price) : '',
        unit: product.uom && product.uom !== 'unit' ? `${t('per')} ${ctx.uom?.(product.uom) ?? product.uom}` : '',
        usd: '',
        weighed: false,
    };
    const price = row.price ?? product.price;
    if (ctx.usd?.rate && price) {
        const dollars = price / 10 ** (ctx.decimals ?? 0) / Number(ctx.usd.rate);
        item.usd = `$${dollars.toFixed(dollars >= 100 ? 0 : 2)}`;
    }
    // Prepacked weighed goods: the weight, the price per kg, the total, and a scale barcode.
    if (product.weighable && row.grams > 0) {
        const total = Math.round((product.price * row.grams) / 1000);
        item.weighed = true;
        item.unit = `${(row.grams / 1000).toFixed(3)} ${ctx.uom?.('kg') ?? 'kg'} × ${ctx.moneyPlain(product.price)}`;
        item.price = fmt(total);
        item.barcode = row.scale_barcode ?? item.barcode;
    }
    return item;
}

function formatDate(iso) {
    const [y, m, d] = String(iso).split('-');
    return y && m && d ? `${d}/${m}/${y}` : String(iso);
}

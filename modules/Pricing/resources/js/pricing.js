// The JavaScript twin of Modules\Pricing\Services\StandardPriceCalculator.
// Both are checked against modules/Pricing/Tests/pricing-cases.json; change them together.
import { allocate, divRound, fromMajor, percent, roundTo } from '@/pos-app/engine/money';

function taxLine(net, qtyMilli, taxes = []) {
    const included = taxes.filter((t) => t.type === 'percent' && t.price_include);
    const excluded = taxes.filter((t) => !(t.type === 'percent' && t.price_include));
    const includedBp = included.reduce((sum, t) => sum + fromMajor(t.amount, 2), 0);
    const base = includedBp > 0 ? divRound(net * 10000, 10000 + includedBp) : net;

    const rows = [];
    let remaining = net - base;
    included.forEach((tax, i) => {
        const amount = i === included.length - 1 ? remaining : percent(base, tax.amount);
        remaining -= amount;
        rows.push({ id: tax.id ?? null, amount, base });
    });
    for (const tax of excluded) {
        const amount = tax.type === 'percent' ? percent(base, tax.amount) : divRound(fromMajor(tax.amount, 0) * qtyMilli, 1000);
        rows.push({ id: tax.id ?? null, amount, base });
    }
    const tax = rows.reduce((s, r) => s + r.amount, 0);
    return { subtotal: base, tax, total: base + tax, taxes: rows };
}

/**
 * @param {Array<{unit_price:number, quantity:string, taxes?:Array, discount_percent?:string, discount_amount?:number}>} lines
 * @param {string} orderDiscountPercent
 * @param {number} cashRounding
 * @param {string} roundingMode nearest | down | up
 * @param {string} servicePercent service charge on the lines' totals (dine-in), untaxed
 */
export function priceOrder(lines, orderDiscountPercent = '0', cashRounding = 0, roundingMode = 'nearest', servicePercent = '0') {
    const rows = lines.map((line) => {
        const qtyMilli = fromMajor(String(line.quantity), 3);
        const gross = divRound(line.unit_price * qtyMilli, 1000);
        let discount = percent(gross, String(line.discount_percent ?? '0'));
        if (line.discount_amount) {
            const sign = gross < 0 ? -1 : 1;
            discount = sign * Math.min(Math.abs(gross), Math.abs(discount) + Math.abs(line.discount_amount));
        }
        return { line, qtyMilli, gross, discount, after: gross - discount };
    });

    const afterTotal = rows.reduce((s, r) => s + r.after, 0);
    const orderDiscount = percent(afterTotal, String(orderDiscountPercent ?? '0'));
    const shares = allocate(orderDiscount, rows.map((r) => Math.abs(r.after)));

    const priced = rows.map((row, i) => {
        const t = taxLine(row.after - shares[i], row.qtyMilli, row.line.taxes);
        return { gross: row.gross, discount: row.discount + shares[i], subtotal: t.subtotal, tax: t.tax, total: t.total, taxes: t.taxes };
    });

    const sum = (key) => priced.reduce((s, l) => s + l[key], 0);
    const service = percent(sum('total'), String(servicePercent ?? '0'));
    const total = sum('total') + service;
    const rounded = roundTo(total, cashRounding, roundingMode);

    return { lines: priced, subtotal: sum('subtotal'), tax: sum('tax'), discount: sum('discount'), service, rounding: rounded - total, total: rounded };
}

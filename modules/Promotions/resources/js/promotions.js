// The JavaScript twin of Modules\Promotions\Support\PromotionEngine.
// Both are checked against modules/Promotions/Tests/promotion-cases.json; change them together.
import { fromMajor, percent } from '@/pos-app/engine/money';

/**
 * The shop's local date, weekday (0 = Sunday) and minutes since midnight.
 * @param {Date} date
 * @param {string} timeZone e.g. "Asia/Baghdad"
 */
export function localTime(date, timeZone) {
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', weekday: 'short', hourCycle: 'h23' })
        .formatToParts(date).map((p) => [p.type, p.value]));
    const weekdays = { Sun: 0, Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6 };
    return { date: `${parts.year}-${parts.month}-${parts.day}`, weekday: weekdays[parts.weekday], minutes: Number(parts.hour) * 60 + Number(parts.minute) };
}

const minutes = (hhmm) => {
    const [h, m] = String(hhmm).split(':').map(Number);
    return h * 60 + (m || 0);
};

/** Is the promotion running at this local time, for this product? */
export function applies(promo, product, local) {
    if (!promo.is_active) return false;
    if (promo.starts_on && local.date < promo.starts_on) return false;
    if (promo.ends_on && local.date > promo.ends_on) return false;
    if (promo.weekdays?.length && !promo.weekdays.includes(local.weekday)) return false;
    if (promo.time_from && promo.time_to) {
        const from = minutes(promo.time_from);
        const to = minutes(promo.time_to);
        const inside = from <= to ? local.minutes >= from && local.minutes < to : local.minutes >= from || local.minutes < to; // past midnight
        if (!inside) return false;
    }
    if (promo.applies_to === 'product') return (promo.product_ids ?? []).includes(product.id);
    if (promo.applies_to === 'category') return (promo.category_ids ?? []).includes(product.category_id);
    return true;
}

/**
 * The discount one promotion gives a line, or null.
 * @returns {{percent: string, amount: number}|null}
 */
export function discountFor(promo, product, quantity, unitPrice, local) {
    if (!applies(promo, product, local)) return null;
    const qtyMilli = fromMajor(String(quantity), 3);
    if (qtyMilli <= 0) return null;
    if (promo.type === 'percent') {
        if (qtyMilli < fromMajor(String(promo.min_qty ?? '0'), 3)) return null;
        return { percent: String(promo.percent), amount: 0 };
    }
    if (promo.type === 'buy_x_get_y') {
        const buy = Number(promo.buy_qty);
        const free = Number(promo.free_qty);
        if (!(buy > 0 && free > 0)) return null;
        const freeUnits = Math.floor(qtyMilli / ((buy + free) * 1000)) * free;
        return freeUnits > 0 ? { percent: '0', amount: unitPrice * freeUnits } : null;
    }
    return null;
}

/**
 * The best promotion for a line (the biggest discount; on a tie the lowest id).
 * @returns {{promotion_id: number, name: string, percent: string, amount: number}|null}
 */
export function bestFor(promotions, product, quantity, unitPrice, local) {
    const gross = Math.round(unitPrice * fromMajor(String(quantity), 3) / 1000);
    let best = null;
    for (const promo of [...promotions].sort((a, b) => a.id - b.id)) {
        const d = discountFor(promo, product, quantity, unitPrice, local);
        if (!d) continue;
        const value = Math.min(gross, percent(gross, d.percent) + d.amount);
        if (!best || value > best.value) best = { promotion_id: promo.id, name: promo.name, percent: d.percent, amount: d.amount, value };
    }
    if (!best) return null;
    const { value, ...rest } = best;
    return rest;
}

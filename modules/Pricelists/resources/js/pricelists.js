// The JavaScript twin of Modules\Pricelists\Support\PricelistEngine.
// Both are checked against modules/Pricelists/Tests/pricelist-cases.json; change them together.
import { fromMajor, percent } from '@/pos-app/engine/money';

function specificity(item, product) {
    if (item.product_id !== null) {
        if (item.product_id === product.id) return 3;
        if (item.product_id === (product.parent_id ?? null)) return 2;
        return null;
    }
    if (item.category_id !== null) return item.category_id === (product.category_id ?? null) ? 1 : null;
    return 0;
}

const greater = (a, b) => {
    for (let i = 0; i < a.length; i++) if (a[i] !== b[i]) return a[i] > b[i];
    return false;
};

/** The unit price the list gives the product at that quantity, or null when no rule applies. */
export function priceFor(items, product, quantity) {
    const qty = Math.abs(fromMajor(String(quantity), 3));
    let best = null;
    let bestKey = null;
    for (const item of items) {
        const rank = specificity(item, product);
        const min = fromMajor(String(item.min_quantity), 3);
        if (rank === null || qty < min) continue;
        const key = [rank, min, -item.id];
        if (bestKey === null || greater(key, bestKey)) {
            best = item;
            bestKey = key;
        }
    }
    if (!best) return null;
    return best.type === 'fixed' ? best.fixed_price : Math.max(0, product.price - percent(product.price, String(best.percent)));
}

import { reactive } from 'vue';

/** The combo being picked on the cashier screen (null when none). */
export const combos = reactive({ menus: {}, picking: null });

/**
 * Asks the cashier for one item per group. Resolves with the picks
 * [{ item_id, product, extra }], null when cancelled, or false when the
 * product is not a combo.
 */
export function pickCombo(pos, product) {
    const groups = combos.menus[product.id];
    if (!groups?.length) return Promise.resolve(false);
    return new Promise((resolve) => {
        const choice = groups.map((g) => (g.items.length === 1 ? g.items[0].id : null));
        combos.picking = { product, groups, choice, resolve, products: pos.productsById };
    });
}

export function finish(picks) {
    const { resolve } = combos.picking ?? {};
    combos.picking = null;
    resolve?.(picks);
}

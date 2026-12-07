import { allocate } from '@/pos-app/engine/money';

/**
 * A combo's price shared by its items, in proportion to their own prices;
 * each item's extra (a bigger drink) goes to its own line. The server checks
 * that the items add up to the combo's price plus the extras.
 */
export function comboUnitPrices(base, picks) {
    const weights = picks.map((p) => Math.max(0, p.weight ?? 0));
    const shares = allocate(base, weights.some((w) => w > 0) ? weights : picks.map(() => 1));
    return picks.map((p, i) => shares[i] + (p.extra ?? 0));
}

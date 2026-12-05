/** Option groups of a product, and whether a choice respects each group's minimum and maximum. */
export function groupsFor(options, productId) {
    const ids = options?.products?.[productId] ?? [];
    return ids.map((id) => options.groups.find((g) => g.id === id)).filter(Boolean);
}

/** @returns {Record<number, string>} group id => problem, empty when the choice is fine */
export function checkChoice(groups, picked) {
    const problems = {};
    for (const g of groups) {
        const n = g.options.filter((o) => picked.has(o.id)).length;
        if (n < g.min) problems[g.id] = 'min';
        else if (g.max > 0 && n > g.max) problems[g.id] = 'max';
    }
    return problems;
}

/** Tapping an option: a group of one choice behaves like radio buttons. */
export function toggleOption(groups, picked, option) {
    const next = new Set(picked);
    const group = groups.find((g) => g.options.some((o) => o.id === option.id));
    if (next.has(option.id)) {
        next.delete(option.id);
        return next;
    }
    if (group && group.max === 1) for (const o of group.options) next.delete(o.id);
    else if (group && group.max > 1 && group.options.filter((o) => next.has(o.id)).length >= group.max) return next;
    next.add(option.id);
    return next;
}

/** A line's lines as the server keeps them (no taxes or screen-only fields). */
export function ticketLines(lines) {
    return lines.map((l) => ({
        key: l.key,
        product_id: l.product_id,
        name: l.name,
        quantity: String(l.quantity),
        unit_price: l.unit_price,
        options: l.options ?? [],
        note: l.note ?? '',
        discount_percent: String(l.discount_percent ?? '0'),
        course: l.course ?? 1,
    }));
}

/** Quantities not sent to the kitchen yet. */
export function unsentCount(lines) {
    return lines.reduce((n, l) => n + Math.max(0, parseFloat(l.quantity) - parseFloat(l.sent ?? '0')), 0);
}

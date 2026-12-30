/**
 * The spaces of the back office: each groups the screens of one kind of work (see App\Core\Menu\MenuRegistry).
 * `art` is a two-tone drawing in ./art, `hue` a tile colour from the tokens.
 */
export const spaces = {
    main: { label: 'Main page', art: 'house', hue: 'blue' },
    sales: { label: 'Sales', art: 'register', hue: 'blue' },
    delivery: { label: 'Delivery', art: 'scooter', hue: 'orange' },
    restaurant: { label: 'Restaurant', art: 'plate', hue: 'rose' },
    catalog: { label: 'Catalog', art: 'basket', hue: 'green' },
    inventory: { label: 'Inventory', art: 'package', hue: 'teal' },
    customers: { label: 'Customers', art: 'people', hue: 'violet' },
    reports: { label: 'Reports', art: 'chart', hue: 'blue' },
    team: { label: 'Team', art: 'badge', hue: 'orange' },
    system: { label: 'Settings', art: 'gear', hue: 'slate' },
};

/** The flat menu as spaces: [{ key, label, art, hue, items, sections: [{ label, items }] }], empty ones left out. */
export function groupMenu(menu) {
    const out = [];
    for (const item of menu) {
        let space = out.find((s) => s.key === item.group);
        if (!space) out.push((space = { key: item.group, ...(spaces[item.group] ?? { label: item.group, art: 'gear', hue: 'slate' }), items: [], sections: [] }));
        space.items.push(item);
        const label = item.section ?? null;
        let section = space.sections.find((s) => s.label === label);
        if (!section) space.sections.push((section = { label, items: [] }));
        section.items.push(item);
    }
    return out;
}

/**
 * The menu item a route belongs to: the same route, or the closest one around it
 * (admin.products.edit → admin.products.index), so exactly one item is lit.
 */
export function activeItem(menu, current) {
    if (!current) return null;
    const exact = menu.find((i) => i.route === current);
    if (exact) return exact;
    let best = null;
    let length = 0;
    for (const item of menu) {
        const base = item.route.replace(/\.(index|show)$/, '');
        if (current.startsWith(`${base}.`) && base.length > length) [best, length] = [item, base.length];
    }
    return best;
}

/** Text as people type it: no hamzas, no ة/ه or ى/ي difference, no diacritics; Kurdish letters as Arabic ones. */
export function plain(text) {
    return String(text ?? '')
        .toLowerCase()
        .replace(/[\u064B-\u0652\u0640]/g, '')
        .replace(/[أإآٱ]/g, 'ا')
        .replace(/ة/g, 'ه')
        .replace(/[ىی]/g, 'ي')
        .replace(/ک/g, 'ك')
        .trim();
}

/** The screens a few typed words find; the name's own matches come before its space's. */
export function findScreens(menu, query, labelOf = (group) => spaces[group]?.label ?? '') {
    const words = plain(query).split(/\s+/).filter(Boolean);
    if (!words.length) return [];
    const scored = [];
    for (const item of menu) {
        const name = plain(item.label);
        const all = `${name} ${plain(item.section)} ${plain(labelOf(item.group))} ${item.key}`;
        if (!words.every((w) => all.includes(w))) continue;
        scored.push([name.startsWith(words[0]) ? 0 : words.every((w) => name.includes(w)) ? 1 : 2, item]);
    }
    return scored.sort((a, b) => a[0] - b[0]).map(([, item]) => item);
}

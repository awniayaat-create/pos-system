/**
 * Applies a catalog change set from the server (GET pos/catalog?since=)
 * to the catalog a screen holds. Pure: returns a new catalog.
 *
 * @param {{products: object[], categories: object[], taxes?: object[], scale?: object, version: number}} catalog
 * @param {{version: number, full: boolean, products: object[], removed: number[], categories: ?object[], taxes: ?object[]}} changes
 */
export function mergeCatalog(catalog, changes) {
    if (changes.full) {
        return {
            ...catalog,
            products: changes.products,
            categories: changes.categories ?? catalog.categories,
            taxes: changes.taxes ?? catalog.taxes,
            version: changes.version,
        };
    }

    const removed = new Set(changes.removed ?? []);
    const changed = new Map((changes.products ?? []).map((p) => [p.id, p]));
    const products = catalog.products
        .filter((p) => !removed.has(p.id))
        .map((p) => changed.get(p.id) ?? p);
    const known = new Set(products.map((p) => p.id));
    for (const p of changed.values()) if (!known.has(p.id)) products.push(p);

    return {
        ...catalog,
        products,
        categories: changes.categories ?? catalog.categories,
        version: Math.max(catalog.version ?? 0, changes.version ?? 0),
    };
}

/** True when the change set changes nothing on screen. */
export const isEmptyChange = (changes) =>
    !changes.full && !changes.products?.length && !changes.removed?.length && !changes.categories;

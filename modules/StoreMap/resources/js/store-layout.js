/**
 * Pure geometry and lookups for the store map (no three.js, so it is tested
 * in Node). One grid cell is half a metre; a fixture's front is the side its
 * products face: rotation 0 faces the bottom of the plan, 90 the inline end,
 * 180 the top, 270 the inline start.
 */

export const KINDS = {
    shelf: { icon: 'rows-3', label: 'Shelf unit', storage: true, size: { w: 6, h: 2 }, levels: 4 },
    wall: { icon: 'rows-3', label: 'Wall shelf', storage: true, size: { w: 8, h: 1 }, levels: 5 },
    fridge: { icon: 'box', label: 'Fridge', storage: true, size: { w: 4, h: 2 }, levels: 4 },
    freezer: { icon: 'box', label: 'Freezer', storage: true, size: { w: 4, h: 2 }, levels: 1 },
    table: { icon: 'layout-grid', label: 'Display table', storage: true, size: { w: 4, h: 3 }, levels: 1 },
    pallet: { icon: 'boxes', label: 'Pallet', storage: true, size: { w: 2, h: 2 }, levels: 3 },
    checkout: { icon: 'store', label: 'Checkout', storage: false, size: { w: 3, h: 2 }, levels: 1 },
    entrance: { icon: 'door-open', label: 'Entrance', storage: false, size: { w: 4, h: 1 }, levels: 1 },
};

/** Length of the front, depth, and the turn (radians) of a fixture in the world. */
export function fixtureFrame(f, rtl = false) {
    const sideways = f.rotation === 90 || f.rotation === 270;
    return {
        length: sideways ? f.h : f.w,
        depth: sideways ? f.w : f.h,
        angle: ((rtl ? -1 : 1) * (f.rotation ?? 0) * Math.PI) / 180,
    };
}

/** Positions per level (set on the fixture, or two per cell of its front). */
export function bayCount(f) {
    return f.bays || f.bay_count || Math.max(1, fixtureFrame(f).length * 2);
}

/** Height of each level's floor above the ground, by kind. */
export function levelHeight(kind, level) {
    switch (kind) {
        case 'fridge':
            return 0.3 + (level - 1) * 0.85;
        case 'freezer':
            return 0.6;
        case 'table':
            return 1.5;
        case 'pallet':
            return 0.25 + (level - 1) * 0.62;
        default:
            return 0.25 + (level - 1) * 0.9;
    }
}

/** How tall a fixture is (for its marker), by kind and levels. */
export function fixtureHeight(f) {
    switch (f.kind) {
        case 'fridge':
            return 0.6 + f.levels * 0.85;
        case 'freezer':
            return 1.5;
        case 'table':
            return 2.1;
        case 'pallet':
            return 0.3 + f.levels * 0.62;
        case 'checkout':
            return 2.4;
        case 'entrance':
            return 2.8;
        default:
            return 0.5 + f.levels * 0.9;
    }
}

/**
 * Where a product box goes in the fixture's own frame (front facing +z):
 * centre and size. Position 1 is at the inline start of the front, seen by
 * someone facing it (their right in Arabic).
 */
export function slotBox(f, slot, rtl = false) {
    const { length, depth } = fixtureFrame(f);
    const bays = bayCount(f);
    const bay = (length * 0.92) / bays;
    const along = (slot.position - 0.5) * bay - (length * 0.92) / 2;
    const flat = f.kind === 'table' || f.kind === 'freezer';
    const h = f.kind === 'pallet' ? 0.56 : flat ? 0.45 : 0.62;
    const d = f.kind === 'pallet' ? depth * 0.85 : depth * (f.kind === 'shelf' || f.kind === 'wall' ? 0.7 : 0.6);
    return {
        x: rtl ? -along : along,
        y: levelHeight(f.kind, slot.level) + h / 2 + 0.05,
        z: f.kind === 'pallet' || flat ? 0 : depth * 0.08,
        w: bay * 0.86,
        h,
        d,
    };
}

/** Every place a product sits, in every area. */
export function findLocations(map, productId) {
    const out = [];
    for (const area of map.areas ?? []) {
        for (const fixture of area.fixtures) {
            for (const slot of fixture.slots) {
                if (slot.product_id === productId) out.push({ area, fixture, slot });
            }
        }
    }
    return out;
}

/** Products on the map matching a name, SKU or barcode (on the device, no server). */
export function searchPlaced(map, q, limit = 12) {
    const term = String(q ?? '').trim().toLowerCase();
    if (!term) return [];
    return Object.values(map.products ?? {})
        .filter((p) => p.name.toLowerCase().includes(term) || (p.sku ?? '').toLowerCase() === term || (p.barcodes ?? []).includes(term))
        .slice(0, limit);
}

/** Slots that need filling, with their fixture and area, worst first. */
export function lowSlots(map) {
    const out = [];
    for (const area of map.areas ?? []) {
        for (const fixture of area.fixtures) {
            for (const slot of fixture.slots) if (slot.low) out.push({ area, fixture, slot, product: map.products?.[slot.product_id] });
        }
    }
    return out.sort((a, b) => (a.product?.on_hand ?? 0) - (b.product?.on_hand ?? 0));
}

/** A colour for a product box: its own, else one picked from its category, else from its id. */
const PALETTE = ['#e76f51', '#2a9d8f', '#e9c46a', '#457b9d', '#8d6cab', '#f4a261', '#43aa8b', '#d1495b', '#577590', '#b5838d'];
export function productColor(p) {
    if (p?.color && /^#[0-9a-f]{6}$/i.test(p.color)) return p.color;
    const key = p?.category_id ?? p?.id ?? 0;
    return PALETTE[Math.abs(key) % PALETTE.length];
}

/** Places side by side on one level (the facings of one product) as one range: A1 · level 2 · 3–6. */
export function groupPlaces(places) {
    const sorted = [...places].sort((a, b) => a.area.id - b.area.id || a.fixture.id - b.fixture.id || a.slot.level - b.slot.level || a.slot.position - b.slot.position);
    const out = [];
    for (const p of sorted) {
        const last = out.at(-1);
        if (last && last.area.id === p.area.id && last.fixture.id === p.fixture.id && last.level === p.slot.level && last.to + 1 === p.slot.position) {
            last.to = p.slot.position;
        } else {
            out.push({ area: p.area, fixture: p.fixture, slot: p.slot, level: p.slot.level, from: p.slot.position, to: p.slot.position });
        }
    }
    return out;
}

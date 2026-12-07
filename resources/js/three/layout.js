/**
 * Pure geometry for the 3D views (no three.js here, so it is easy to test).
 * Plans are drawn on a grid of cells; one cell is one world unit. Grid x runs
 * from the inline start, so in Arabic (rtl) the first column is on the right,
 * the same as the 2D plan; grid y runs away from the camera's default spot.
 */

/** The world centre (x, z) of a box on the grid, with the plan centred on the origin. */
export function cellCenter(box, { cols, rows, rtl = false }) {
    const w = box.w ?? 1;
    const h = box.h ?? 1;
    const gx = box.x + w / 2;
    return {
        x: (rtl ? cols - gx : gx) - cols / 2,
        z: box.y + h / 2 - rows / 2,
    };
}

/**
 * Where the chairs of a table go, relative to its centre, each facing it.
 * Round tables spread them on a circle; rectangles share them between the
 * sides by length (long sides first), the way staff set a real table.
 */
export function chairSpots(table, gap = 0.5) {
    const seats = Math.max(0, Math.min(24, Math.round(table.seats ?? 0)));
    const w = table.w ?? 2;
    const h = table.h ?? 2;
    if (!seats) return [];
    if (table.shape === 'round') {
        const r = Math.min(w, h) * 0.4 + gap;
        return Array.from({ length: seats }, (_, i) => {
            const a = (i / seats) * Math.PI * 2 + Math.PI / seats;
            return { x: Math.sin(a) * r, z: Math.cos(a) * r, angle: a + Math.PI };
        });
    }
    const tw = w * 0.8;
    const th = h * 0.8;
    // Seats per side, by side length: [front, back, start, end].
    const sides = [
        { len: tw, n: 0, at: (t) => ({ x: (t - 0.5) * tw, z: th / 2 + gap, angle: Math.PI }) },
        { len: tw, n: 0, at: (t) => ({ x: (0.5 - t) * tw, z: -th / 2 - gap, angle: 0 }) },
        { len: th, n: 0, at: (t) => ({ x: -tw / 2 - gap, z: (0.5 - t) * th, angle: Math.PI / 2 }) },
        { len: th, n: 0, at: (t) => ({ x: tw / 2 + gap, z: (t - 0.5) * th, angle: -Math.PI / 2 }) },
    ];
    for (let i = 0; i < seats; i++) {
        // The side with the most room per chair takes the next one.
        const best = sides.reduce((a, b) => (b.len / (b.n + 1) > a.len / (a.n + 1) ? b : a));
        best.n++;
    }
    return sides.flatMap((s) => Array.from({ length: s.n }, (_, i) => s.at((i + 1) / (s.n + 1))));
}

/** How far a camera with this vertical field of view must be to see a w × d area. */
export function fitDistance(width, depth, fovDeg = 40, aspect = 1.5, margin = 1.15) {
    const fov = (fovDeg * Math.PI) / 180;
    const byHeight = (depth * margin) / 2 / Math.tan(fov / 2);
    const byWidth = (width * margin) / 2 / Math.tan(fov / 2) / Math.max(aspect, 0.1);
    return Math.max(byHeight, byWidth);
}

/** "79 70 229" (a design-token triple) → [r, g, b] in 0..1; null when unreadable. */
export function parseTriple(value) {
    const parts = String(value ?? '').trim().split(/[\s,]+/).map(Number);
    if (parts.length < 3 || parts.some((n) => Number.isNaN(n))) return null;
    return parts.slice(0, 3).map((n) => Math.max(0, Math.min(255, n)) / 255);
}

/** Linear interpolation of two numbers / easing used by camera moves. */
export const lerp = (a, b, t) => a + (b - a) * t;
export const easeInOut = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);

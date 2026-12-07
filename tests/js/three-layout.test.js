import { describe, expect, it } from 'vitest';
import { cellCenter, chairSpots, easeInOut, fitDistance, parseTriple } from '@/three/layout';
import { markTourSeen, placeCard, tourSeen } from '@/ui/components/tour';

describe('3D layout', () => {
    it('centres boxes on the plan and mirrors it in right-to-left', () => {
        const grid = { cols: 24, rows: 16 };
        expect(cellCenter({ x: 0, y: 0, w: 2, h: 2 }, grid)).toEqual({ x: -11, z: -7 });
        expect(cellCenter({ x: 0, y: 0, w: 2, h: 2 }, { ...grid, rtl: true })).toEqual({ x: 11, z: -7 });
        expect(cellCenter({ x: 11, y: 7, w: 2, h: 2 }, grid)).toEqual({ x: 0, z: 0 });
        expect(cellCenter({ x: 3, y: 4 }, grid)).toEqual({ x: -8.5, z: -3.5 });
    });

    it('puts one chair per seat around a round table, all facing it', () => {
        const spots = chairSpots({ shape: 'round', seats: 6, w: 3, h: 3 });
        expect(spots).toHaveLength(6);
        const radii = spots.map((s) => Math.hypot(s.x, s.z));
        for (const r of radii) expect(r).toBeCloseTo(radii[0], 6);
        for (const s of spots) {
            // Facing the centre: the chair's forward vector (sin, cos of its angle) points back to it.
            const fx = Math.sin(s.angle);
            const fz = Math.cos(s.angle);
            expect(fx * -s.x + fz * -s.z).toBeGreaterThan(0);
        }
    });

    it('shares chairs between the sides of a long table by length', () => {
        const spots = chairSpots({ shape: 'square', seats: 10, w: 8, h: 4 });
        expect(spots).toHaveLength(10);
        const front = spots.filter((s) => s.z > 1.6).length;
        const ends = spots.filter((s) => Math.abs(s.x) > 3.2).length;
        expect(front).toBeGreaterThan(ends);
        // Every chair sits outside the table top.
        for (const s of spots) expect(Math.abs(s.x) > 3.2 || Math.abs(s.z) > 1.6).toBe(true);
        expect(chairSpots({ shape: 'square', seats: 0, w: 2, h: 2 })).toEqual([]);
        expect(chairSpots({ shape: 'square', seats: 500, w: 2, h: 2 })).toHaveLength(24);
    });

    it('backs the camera off further for wider areas and narrower screens', () => {
        expect(fitDistance(24, 16, 40, 1.5)).toBeGreaterThan(fitDistance(12, 8, 40, 1.5));
        expect(fitDistance(24, 16, 40, 0.7)).toBeGreaterThan(fitDistance(24, 16, 40, 1.8));
    });

    it('reads design-token colours', () => {
        expect(parseTriple('79 70 229')).toEqual([79 / 255, 70 / 255, 229 / 255]);
        expect(parseTriple(' 255, 0, 300 ')).toEqual([1, 0, 1]);
        expect(parseTriple('')).toBeNull();
        expect(easeInOut(0)).toBe(0);
        expect(easeInOut(1)).toBe(1);
        expect(easeInOut(0.5)).toBeCloseTo(0.5);
    });
});

describe('guided tour', () => {
    const viewport = { width: 1000, height: 800 };
    const card = { width: 320, height: 160 };

    it('puts the card under the target, or over it when there is no room', () => {
        const below = placeCard({ left: 100, top: 100, width: 50, height: 40 }, viewport, card);
        expect(below.side).toBe('bottom');
        expect(below.top).toBe(154);
        const above = placeCard({ left: 100, top: 700, width: 50, height: 40 }, viewport, card);
        expect(above.side).toBe('top');
        expect(above.top).toBe(700 - 14 - 160);
    });

    it('keeps the card on screen, and inside a target that fills the screen', () => {
        const edge = placeCard({ left: 980, top: 100, width: 20, height: 20 }, viewport, card);
        expect(edge.left + card.width).toBeLessThanOrEqual(viewport.width - 14);
        const big = placeCard({ left: 0, top: 0, width: 1000, height: 800 }, viewport, card);
        expect(big.side).toBe('center');
        expect(big.top + card.height).toBeLessThanOrEqual(800);
    });

    it('remembers a finished tour on the device', () => {
        const store = new Map();
        const storage = { getItem: (k) => store.get(k) ?? null, setItem: (k, v) => store.set(k, v) };
        expect(tourSeen('floor3d', storage)).toBe(false);
        markTourSeen('floor3d', storage);
        expect(tourSeen('floor3d', storage)).toBe(true);
        expect(tourSeen(null, storage)).toBe(false);
    });
});

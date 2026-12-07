import { THREE, RoundedBoxGeometry, disposeTree, floorTexture } from '@/three/stage';
import { cellCenter } from '@/three/layout';
import { KINDS, fixtureFrame, fixtureHeight, levelHeight, productColor, slotBox } from '../store-layout';

const WALL_H = 3.2;

/**
 * Builds a store area in a stage: the floor, walls on three sides, every
 * fixture by kind (shelves, fridges with lit glass, freezers, display tables,
 * pallets, checkouts, the entrance) and a box per product on its level and
 * position, coloured by product. Returns what the view needs to light up a
 * product's places and to pin markers, without building the scene again.
 */
export function buildStore(stage, { area, products = {}, rtl = false }) {
    const { theme } = stage;
    const cols = area.cols;
    const rows = area.rows;
    const root = new THREE.Group();
    stage.scene.add(root);
    stage.fitShadows(Math.max(cols, rows) * 0.75);
    const grid = { cols, rows, rtl };

    const mat = {
        board: new THREE.MeshStandardMaterial({ color: theme.dark ? 0x9aa3b2 : 0xe9ebef, roughness: 0.45, metalness: 0.3 }),
        frame: new THREE.MeshStandardMaterial({ color: theme.dark ? 0x3a4252 : 0x5b6472, roughness: 0.4, metalness: 0.6 }),
        wall: new THREE.MeshStandardMaterial({ color: theme.dark ? 0x232a38 : 0xfbfaf8, roughness: 0.9 }),
        trim: new THREE.MeshStandardMaterial({ color: theme.primary, roughness: 0.5 }),
        glass: new THREE.MeshStandardMaterial({ color: 0xcfe8ff, roughness: 0.05, metalness: 0.1, transparent: true, opacity: 0.18, depthWrite: false }),
        light: new THREE.MeshStandardMaterial({ color: 0xffffff, emissive: 0xeaf4ff, emissiveIntensity: 0.9 }),
        white: new THREE.MeshStandardMaterial({ color: 0xf3f4f6, roughness: 0.35 }),
        wood: new THREE.MeshStandardMaterial({ color: theme.dark ? 0x8a6444 : 0xc8a074, roughness: 0.7 }),
        dark: new THREE.MeshStandardMaterial({ color: 0x1f2329, roughness: 0.5 }),
    };

    // ---- floor and walls ----
    const slab = new THREE.Mesh(new THREE.BoxGeometry(cols + 0.6, 0.4, rows + 0.6), [
        mat.white, mat.white, new THREE.MeshStandardMaterial({ map: floorTexture(theme, cols, rows, { tile: 2 }), roughness: 0.6 }), mat.white, mat.white, mat.white,
    ]);
    slab.position.y = -0.2;
    slab.receiveShadow = true;
    root.add(slab);
    const wall = (w, d, x, z) => {
        const m = new THREE.Mesh(new THREE.BoxGeometry(w, WALL_H, d), mat.wall);
        m.position.set(x, WALL_H / 2, z);
        m.receiveShadow = true;
        root.add(m);
        const band = new THREE.Mesh(new THREE.BoxGeometry(w + 0.02, 0.14, d + 0.02), mat.trim);
        band.position.set(x, WALL_H - 0.07, z);
        root.add(band);
    };
    wall(cols + 0.6, 0.3, 0, -rows / 2 - 0.15);
    wall(0.3, rows + 0.6, -cols / 2 - 0.15, 0);
    wall(0.3, rows + 0.6, cols / 2 + 0.15, 0);

    const fixtures = new Map();
    const boxGeo = new RoundedBoxGeometry(1, 1, 1, 2, 0.06);
    const productMats = new Map();
    const productMat = (p) => {
        const color = productColor(p);
        if (!productMats.has(color)) productMats.set(color, new THREE.MeshStandardMaterial({ color, roughness: 0.55 }));
        return productMats.get(color);
    };

    for (const f of area.fixtures) {
        const c = cellCenter(f, grid);
        const { length, depth, angle } = fixtureFrame(f, rtl);
        const g = new THREE.Group();
        g.position.set(c.x, 0, c.z);
        g.rotation.y = angle;
        const add = (geo, m, x, y, z) => {
            const mesh = new THREE.Mesh(geo, m);
            mesh.position.set(x, y, z);
            mesh.castShadow = true;
            mesh.receiveShadow = true;
            g.add(mesh);
            return mesh;
        };
        const L = length * 0.96;
        const D = depth * 0.9;
        const height = fixtureHeight(f);

        if (f.kind === 'shelf' || f.kind === 'wall') {
            add(new THREE.BoxGeometry(L, height, 0.08), mat.frame, 0, height / 2, -D / 2 + 0.04);
            add(new THREE.BoxGeometry(L, 0.22, D), mat.frame, 0, 0.11, 0);
            for (const s of [-1, 1]) add(new THREE.BoxGeometry(0.08, height, D), mat.frame, (s * L) / 2, height / 2, 0);
            for (let l = 1; l <= f.levels; l++) add(new THREE.BoxGeometry(L - 0.1, 0.05, D * 0.95), mat.board, 0, levelHeight(f.kind, l), 0.02);
            // A price strip in the brand colour on every level.
            for (let l = 1; l <= f.levels; l++) add(new THREE.BoxGeometry(L - 0.1, 0.08, 0.02), mat.trim, 0, levelHeight(f.kind, l) - 0.02, D / 2);
        } else if (f.kind === 'fridge') {
            // The cabinet: back and sides, open at the front behind the glass door.
            add(new THREE.BoxGeometry(L, height, 0.08), mat.white, 0, height / 2, -D / 2 + 0.04);
            for (const s of [-1, 1]) add(new THREE.BoxGeometry(0.1, height, D), mat.white, (s * L) / 2, height / 2, 0);
            add(new THREE.BoxGeometry(L, 0.25, D), mat.white, 0, 0.125, 0);
            add(new THREE.BoxGeometry(L - 0.16, height - 0.5, 0.04), mat.glass, 0, height / 2 + 0.05, D / 2 - 0.02).castShadow = false;
            add(new THREE.BoxGeometry(L - 0.2, 0.06, 0.06), mat.light, 0, height - 0.32, D / 2 - 0.1);
            add(new THREE.BoxGeometry(L, 0.24, 0.1), mat.trim, 0, height - 0.12, D / 2);
            for (let l = 1; l <= f.levels; l++) add(new THREE.BoxGeometry(L - 0.2, 0.04, D * 0.85), mat.board, 0, levelHeight(f.kind, l), 0);
        } else if (f.kind === 'freezer') {
            add(new RoundedBoxGeometry(L, 1.2, D, 2, 0.06), mat.white, 0, 0.6, 0);
            add(new THREE.BoxGeometry(L - 0.15, 0.04, D - 0.15), mat.glass, 0, 1.22, 0).castShadow = false;
            add(new THREE.BoxGeometry(L + 0.02, 0.12, D + 0.02), mat.trim, 0, 1.2, 0);
        } else if (f.kind === 'table') {
            add(new RoundedBoxGeometry(L, 0.12, D, 2, 0.04), mat.wood, 0, 1.45, 0);
            for (const [sx, sz] of [[1, 1], [1, -1], [-1, 1], [-1, -1]]) add(new THREE.CylinderGeometry(0.06, 0.06, 1.4, 8), mat.frame, sx * (L / 2 - 0.2), 0.7, sz * (D / 2 - 0.2));
        } else if (f.kind === 'pallet') {
            add(new THREE.BoxGeometry(L, 0.06, D), mat.wood, 0, 0.22, 0);
            for (const s of [-1, 0, 1]) add(new THREE.BoxGeometry(L, 0.16, 0.18), mat.wood, 0, 0.1, (s * D) / 2.4);
        } else if (f.kind === 'checkout') {
            add(new RoundedBoxGeometry(L, 1.6, D * 0.7, 2, 0.05), mat.wood, 0, 0.8, -D * 0.1);
            add(new THREE.BoxGeometry(L * 0.6, 0.04, D * 0.5), mat.dark, -L * 0.15, 1.62, -D * 0.1);
            const screen = add(new RoundedBoxGeometry(0.9, 0.62, 0.06, 2, 0.02), mat.dark, L * 0.3, 2.05, -D * 0.1);
            screen.rotation.x = -0.25;
        } else if (f.kind === 'entrance') {
            const rug = add(new RoundedBoxGeometry(L, 0.04, D, 2, 0.02), mat.trim, 0, 0.02, 0);
            rug.castShadow = false;
            add(new THREE.BoxGeometry(0.2, WALL_H - 0.4, 0.2), mat.wall, -L / 2, (WALL_H - 0.4) / 2, 0);
            add(new THREE.BoxGeometry(0.2, WALL_H - 0.4, 0.2), mat.wall, L / 2, (WALL_H - 0.4) / 2, 0);
            add(new THREE.BoxGeometry(L + 0.2, 0.24, 0.24), mat.trim, 0, WALL_H - 0.4, 0);
        }

        // Products: a box per slot; empty or low ones are drawn faint.
        const boxes = [];
        if (KINDS[f.kind]?.storage) {
            for (const slot of f.slots) {
                const p = products[slot.product_id];
                const b = slotBox(f, slot, rtl);
                const stack = f.kind === 'pallet' ? 1 : f.kind === 'table' || f.kind === 'freezer' ? 2 : 3;
                const group = new THREE.Group();
                for (let i = 0; i < stack; i++) {
                    const m = new THREE.Mesh(boxGeo, productMat(p));
                    const each = f.kind === 'pallet' ? b.h : b.h * 0.95;
                    m.scale.set(b.w, each, b.d / stack - 0.02);
                    m.position.set(0, 0, (i - (stack - 1) / 2) * (b.d / stack));
                    m.castShadow = true;
                    group.add(m);
                }
                group.position.set(b.x, b.y, b.z);
                if (slot.low) group.children.forEach((m, i) => (m.visible = i === stack - 1)); // only the front one left
                g.add(group);
                stage.pickable(group, `slot:${slot.id}`);
                boxes.push({ slot, group, mesh: group.children, base: productMat(p) });
            }
        }
        stage.pickable(g, `fixture:${f.id}`);
        root.add(g);
        fixtures.set(f.id, { fixture: f, group: g, boxes, x: c.x, z: c.z, height });
    }

    // ---- highlight a product's places ----
    const focusMat = new THREE.MeshStandardMaterial({ color: theme.primary, emissive: theme.primary, emissiveIntensity: 0.6, roughness: 0.4 });
    let stopPulse = null;
    function highlight(productId, { fixtureId = null } = {}) {
        let any = false;
        for (const o of fixtures.values()) {
            const lit = fixtureId === o.fixture.id;
            o.group.position.y = lit ? 0.04 : 0;
            for (const b of o.boxes) {
                const on = productId !== null && b.slot.product_id === productId;
                any ||= on;
                for (const m of b.mesh) {
                    m.material = on ? focusMat : b.base;
                }
                b.group.scale.setScalar(on ? 1.08 : 1);
            }
        }
        stopPulse?.();
        stopPulse = any ? stage.animate((t) => (focusMat.emissiveIntensity = 0.4 + 0.7 * (0.5 + 0.5 * Math.sin(t * 4)))) : null;
        stage.invalidate();
    }

    /** World point just above a slot, for its marker. */
    function slotPoint(fixtureId, slotId) {
        const o = fixtures.get(fixtureId);
        const b = o?.boxes.find((x) => x.slot.id === slotId);
        if (!b) return null;
        const v = new THREE.Vector3();
        b.group.getWorldPosition(v);
        return { x: v.x, y: v.y + 0.36, z: v.z };
    }

    return {
        root,
        fixtures,
        highlight,
        slotPoint,
        dispose() {
            stopPulse?.();
            stage.clearPickables();
            stage.scene.remove(root);
            disposeTree(root);
            focusMat.dispose();
        },
    };
}

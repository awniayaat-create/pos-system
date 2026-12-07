import { THREE, RoundedBoxGeometry, disposeTree, floorTexture, glowTexture } from '@/three/stage';
import { cellCenter, chairSpots } from '@/three/layout';

export const COLS = 24;
export const ROWS = 16;
// One grid cell is half a metre: a table is 1.5 units high, a chair seat 0.9.
const TABLE_H = 1.45;
const SEAT_H = 0.85;
const WALL_H = 2.6;

/** Points of interest a floor can show (entrance, kitchen…), placed on the grid like tables. */
export const MARKER_TYPES = {
    entrance: { icon: 'door-open', label: 'Entrance', size: { w: 3, h: 1 } },
    kitchen: { icon: 'chef-hat', label: 'Kitchen', size: { w: 4, h: 2 } },
    cashier: { icon: 'store', label: 'Cashier', size: { w: 3, h: 2 } },
    bar: { icon: 'utensils', label: 'Bar', size: { w: 5, h: 1 } },
    restroom: { icon: 'users', label: 'Restrooms', size: { w: 2, h: 2 } },
    plant: { icon: 'sparkles', label: 'Plant', size: { w: 1, h: 1 } },
};

/** The colour key of a table's state (shared with the 2D plan's legend). */
export function stateColor(theme, state) {
    return { free: theme.muted, taken: theme.primary, unsent: theme.warning, ready: theme.success }[state] ?? theme.muted;
}

/**
 * Builds a floor in a stage: the slab with its tiles, walls on three sides
 * (the front is cut away like a doll's house), every table with its chairs,
 * and the points of interest. Returns what the view needs to recolour tables
 * by state and to place hotspots, without building the scene again.
 */
export function buildFloor(stage, { tables = [], markers = [], rtl = false }) {
    const { theme } = stage;
    const root = new THREE.Group();
    root.name = 'floor';
    stage.scene.add(root);
    stage.fitShadows(16);
    const opts = { cols: COLS, rows: ROWS, rtl };

    // ---- materials (shared) ----
    const wood = new THREE.MeshStandardMaterial({ color: theme.dark ? 0x8a6444 : 0xc19468, roughness: 0.5, metalness: 0.02 });
    const metal = new THREE.MeshStandardMaterial({ color: 0x2b2f36, roughness: 0.35, metalness: 0.7 });
    const shell = new THREE.MeshStandardMaterial({ color: theme.dark ? 0x485164 : 0xf1eee9, roughness: 0.6 });
    const wall = new THREE.MeshStandardMaterial({ color: theme.dark ? 0x232a38 : 0xfbfaf8, roughness: 0.9 });
    const trim = new THREE.MeshStandardMaterial({ color: theme.primary, roughness: 0.5 });
    const steel = new THREE.MeshStandardMaterial({ color: 0xc9cdd3, roughness: 0.25, metalness: 0.85 });
    const leaf = new THREE.MeshStandardMaterial({ color: 0x3f8f5a, roughness: 0.8, flatShading: true });
    const pot = new THREE.MeshStandardMaterial({ color: 0xb45f3c, roughness: 0.7 });

    // ---- the slab and walls ----
    const slab = new THREE.Mesh(new THREE.BoxGeometry(COLS + 0.6, 0.4, ROWS + 0.6), [
        shell, shell, new THREE.MeshStandardMaterial({ map: floorTexture(theme, COLS, ROWS), roughness: 0.75 }), shell, shell, shell,
    ]);
    slab.position.y = -0.2;
    slab.receiveShadow = true;
    root.add(slab);

    const addWall = (w, d, x, z) => {
        const m = new THREE.Mesh(new THREE.BoxGeometry(w, WALL_H, d), wall);
        m.position.set(x, WALL_H / 2, z);
        m.castShadow = true;
        m.receiveShadow = true;
        root.add(m);
        const band = new THREE.Mesh(new THREE.BoxGeometry(w + 0.02, 0.12, d + 0.02), trim);
        band.position.set(x, WALL_H - 0.06, z);
        root.add(band);
    };
    addWall(COLS + 0.6, 0.3, 0, -ROWS / 2 - 0.15);
    addWall(0.3, ROWS + 0.6, -COLS / 2 - 0.15, 0);
    addWall(0.3, ROWS + 0.6, COLS / 2 + 0.15, 0);

    // ---- tables ----
    const legGeo = new THREE.CylinderGeometry(0.06, 0.06, TABLE_H - 0.1, 10);
    const pedestalGeo = new THREE.CylinderGeometry(0.1, 0.1, TABLE_H - 0.1, 12);
    const footGeo = new THREE.CylinderGeometry(0.55, 0.6, 0.06, 24);
    const seatGeo = new RoundedBoxGeometry(0.78, 0.12, 0.74, 2, 0.05);
    const backGeo = new RoundedBoxGeometry(0.78, 0.8, 0.1, 2, 0.04);
    const chairLegGeo = new THREE.CylinderGeometry(0.035, 0.035, SEAT_H, 8);
    const ringGeo = new THREE.RingGeometry(0.94, 1, 64);
    const glowTex = glowTexture();

    const tableObjects = new Map();
    for (const table of tables) {
        const c = cellCenter(table, opts);
        const group = new THREE.Group();
        group.position.set(c.x, 0, c.z);
        const tw = table.w * 0.8;
        const th = table.h * 0.8;
        const round = table.shape === 'round';

        const topGeo = round ? new THREE.CylinderGeometry(Math.min(tw, th) / 2, Math.min(tw, th) / 2, 0.1, 48) : new RoundedBoxGeometry(tw, 0.1, th, 3, 0.04);
        const top = new THREE.Mesh(topGeo, wood);
        top.position.y = TABLE_H;
        top.castShadow = true;
        top.receiveShadow = true;
        group.add(top);
        if (round) {
            const ped = new THREE.Mesh(pedestalGeo, metal);
            ped.position.y = (TABLE_H - 0.1) / 2;
            ped.castShadow = true;
            const foot = new THREE.Mesh(footGeo, metal);
            foot.position.y = 0.03;
            group.add(ped, foot);
        } else {
            for (const [sx, sz] of [[1, 1], [1, -1], [-1, 1], [-1, -1]]) {
                const leg = new THREE.Mesh(legGeo, metal);
                leg.position.set(sx * (tw / 2 - 0.15), (TABLE_H - 0.1) / 2, sz * (th / 2 - 0.15));
                leg.castShadow = true;
                group.add(leg);
            }
        }

        // Chairs: their cushions take the table's state colour.
        const cushion = new THREE.MeshStandardMaterial({ color: theme.muted, roughness: 0.55 });
        for (const spot of chairSpots(table)) {
            const chair = new THREE.Group();
            chair.position.set(spot.x, 0, spot.z);
            chair.rotation.y = spot.angle;
            const seat = new THREE.Mesh(seatGeo, cushion);
            seat.position.y = SEAT_H;
            seat.castShadow = true;
            const back = new THREE.Mesh(backGeo, shell);
            back.position.set(0, SEAT_H + 0.45, 0.34);
            back.castShadow = true;
            chair.add(seat, back);
            for (const [lx, lz] of [[0.3, 0.28], [-0.3, 0.28], [0.3, -0.28], [-0.3, -0.28]]) {
                const leg = new THREE.Mesh(chairLegGeo, metal);
                leg.position.set(lx, SEAT_H / 2, lz);
                chair.add(leg);
            }
            group.add(chair);
        }

        // The state ring on the floor and the glow when food is ready.
        // An ellipse around the table and its chairs (a long table gets a long ring).
        const rx = (round ? Math.min(tw, th) : tw) / 2 + 1.05;
        const rz = (round ? Math.min(tw, th) : th) / 2 + 1.05;
        const reach = Math.max(rx, rz);
        const ringMat = new THREE.MeshBasicMaterial({ color: theme.muted, transparent: true, opacity: 0.0, depthWrite: false });
        const ring = new THREE.Mesh(ringGeo, ringMat);
        ring.rotation.x = -Math.PI / 2;
        ring.position.y = 0.012;
        ring.scale.set(rx, rz, 1);
        const pad = new THREE.Mesh(new THREE.CircleGeometry(1, 48), new THREE.MeshBasicMaterial({ color: theme.muted, transparent: true, opacity: 0, depthWrite: false }));
        pad.rotation.x = -Math.PI / 2;
        pad.position.y = 0.01;
        pad.scale.set(rx, rz, 1);
        const glow = new THREE.Mesh(new THREE.PlaneGeometry(1, 1), new THREE.MeshBasicMaterial({ map: glowTex, color: theme.success, transparent: true, opacity: 0.9, depthWrite: false, blending: THREE.AdditiveBlending }));
        glow.rotation.x = -Math.PI / 2;
        glow.position.y = 0.02;
        glow.scale.set(rx * 2.6, rz * 2.6, 1);
        glow.visible = false;
        group.add(pad, ring, glow);

        // The whole table (and its chairs) answers a tap.
        stage.pickable(group, table.id);
        root.add(group);
        tableObjects.set(table.id, { group, ring, pad, glow, cushion, top: TABLE_H, x: c.x, z: c.z, reach, rx, rz });
    }

    // ---- points of interest ----
    const markerCenters = [];
    for (const [i, m] of markers.entries()) {
        const def = MARKER_TYPES[m.type];
        if (!def) continue;
        const box = { x: m.x, y: m.y, w: m.w ?? def.size.w, h: m.h ?? def.size.h };
        const c = cellCenter(box, opts);
        const g = new THREE.Group();
        g.position.set(c.x, 0, c.z);
        const W = box.w * 0.92;
        const D = box.h * 0.92;
        let height = 1.6;
        const add = (geo, mat, x, y, z) => {
            const mesh = new THREE.Mesh(geo, mat);
            mesh.position.set(x, y, z);
            mesh.castShadow = true;
            mesh.receiveShadow = true;
            g.add(mesh);
            return mesh;
        };
        if (m.type === 'entrance') {
            const mat = new THREE.MeshStandardMaterial({ color: theme.primary, roughness: 0.9, transparent: true, opacity: 0.85 });
            const rug = new THREE.Mesh(new RoundedBoxGeometry(W, 0.04, D, 2, 0.02), mat);
            rug.position.y = 0.02;
            g.add(rug);
            add(new THREE.BoxGeometry(0.18, WALL_H, 0.18), wall, -W / 2, WALL_H / 2, 0);
            add(new THREE.BoxGeometry(0.18, WALL_H, 0.18), wall, W / 2, WALL_H / 2, 0);
            add(new THREE.BoxGeometry(W + 0.18, 0.22, 0.2), trim, 0, WALL_H, 0);
            height = WALL_H + 0.2;
        } else if (m.type === 'kitchen') {
            add(new RoundedBoxGeometry(W, 1.8, D, 2, 0.04), steel, 0, 0.9, 0);
            add(new THREE.BoxGeometry(W * 0.98, 0.06, 0.5), wood, 0, 1.83, D / 2 - 0.2);
            add(new THREE.BoxGeometry(W * 0.6, 0.5, D * 0.6), steel, 0, WALL_H, 0);
            height = WALL_H + 0.3;
        } else if (m.type === 'cashier') {
            add(new RoundedBoxGeometry(W, 1.7, D * 0.7, 3, 0.06), wood, 0, 0.85, D * 0.15);
            add(new THREE.BoxGeometry(W + 0.02, 0.08, D * 0.72), shell, 0, 1.72, D * 0.15);
            const screen = add(new RoundedBoxGeometry(0.9, 0.6, 0.06, 2, 0.02), metal, 0, 2.15, D * 0.1);
            screen.rotation.x = -0.2;
            height = 2.6;
        } else if (m.type === 'bar') {
            add(new RoundedBoxGeometry(W, 1.9, D * 0.6, 3, 0.05), wood, 0, 0.95, -D * 0.2);
            add(new THREE.BoxGeometry(W + 0.1, 0.08, D * 0.75), metal, 0, 1.94, -D * 0.2);
            const stools = Math.max(1, Math.floor(W / 1.1));
            for (let s = 0; s < stools; s++) {
                const sx = (s + 0.5) * (W / stools) - W / 2;
                add(new THREE.CylinderGeometry(0.28, 0.28, 0.08, 20), trim, sx, 1.25, D * 0.35);
                add(new THREE.CylinderGeometry(0.04, 0.04, 1.2, 8), metal, sx, 0.6, D * 0.35);
            }
            height = 2.4;
        } else if (m.type === 'restroom') {
            add(new THREE.BoxGeometry(W, WALL_H, D), wall, 0, WALL_H / 2, 0);
            add(new THREE.BoxGeometry(0.7, 1.9, 0.04), trim, 0, 0.95, D / 2 + 0.02);
            height = WALL_H + 0.2;
        } else if (m.type === 'plant') {
            add(new THREE.CylinderGeometry(0.32, 0.24, 0.6, 16), pot, 0, 0.3, 0);
            add(new THREE.IcosahedronGeometry(0.55, 1), leaf, 0, 1.05, 0);
            add(new THREE.IcosahedronGeometry(0.38, 1), leaf, 0.2, 1.5, 0.1);
            height = 2;
        }
        root.add(g);
        markerCenters.push({ key: `m${i}`, type: m.type, label: m.label || null, icon: def.icon, x: c.x, z: c.z, y: height });
    }

    // ---- state colours and the pulse of ready tables ----
    let stopPulse = null;
    function setStates(states, { hover = null, focus = null } = {}) {
        let anyReady = false;
        for (const [id, o] of tableObjects) {
            const state = states[id] ?? 'free';
            const color = stateColor(theme, state);
            const lit = id === hover || id === focus;
            o.cushion.color.copy(state === 'free' ? theme.muted : color);
            o.ring.material.color.copy(lit ? theme.primary : color);
            o.ring.material.opacity = state === 'free' && !lit ? 0.35 : 0.95;
            o.pad.material.color.copy(lit ? theme.primary : color);
            o.pad.material.opacity = state === 'free' ? (lit ? 0.12 : 0) : 0.14;
            o.glow.visible = state === 'ready';
            o.group.position.y = lit ? 0.06 : 0;
            anyReady ||= state === 'ready';
        }
        if (anyReady && !stopPulse) {
            stopPulse = stage.animate((t) => {
                const k = 0.55 + 0.45 * Math.sin(t * 3.2);
                for (const o of tableObjects.values()) {
                    if (!o.glow.visible) continue;
                    o.glow.material.opacity = 0.35 + 0.5 * k;
                    o.glow.scale.set(o.rx * (2.3 + 0.4 * k), o.rz * (2.3 + 0.4 * k), 1);
                }
            });
        } else if (!anyReady && stopPulse) {
            stopPulse();
            stopPulse = null;
        }
        stage.invalidate();
    }

    return {
        root,
        tables: tableObjects,
        markers: markerCenters,
        setStates,
        dispose() {
            stopPulse?.();
            stage.clearPickables();
            stage.scene.remove(root);
            disposeTree(root);
            glowTex.dispose();
        },
    };
}

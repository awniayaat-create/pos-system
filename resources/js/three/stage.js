import * as THREE from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { RoundedBoxGeometry } from 'three/examples/jsm/geometries/RoundedBoxGeometry.js';
import { easeInOut, fitDistance, lerp, parseTriple } from './layout';

export { THREE, RoundedBoxGeometry };

/** Can this device draw WebGL? (Old tablets and some kiosks cannot: they keep the 2D plan.) */
export function webglAvailable() {
    try {
        const canvas = document.createElement('canvas');
        return !!(window.WebGL2RenderingContext && canvas.getContext('webgl2')) || !!canvas.getContext('webgl');
    } catch {
        return false;
    }
}

/** The design tokens as three.js colours, so the 3D views follow the brand colour and dark mode. */
export function readTheme(el = document.documentElement) {
    const css = getComputedStyle(el);
    const color = (name, fallback) => {
        const rgb = parseTriple(css.getPropertyValue(`--color-${name}`)) ?? fallback;
        return new THREE.Color().setRGB(rgb[0], rgb[1], rgb[2], THREE.SRGBColorSpace);
    };
    return {
        dark: document.documentElement.classList.contains('dark'),
        primary: color('primary', [0.31, 0.27, 0.9]),
        success: color('success', [0.02, 0.59, 0.41]),
        warning: color('warning', [0.85, 0.47, 0.02]),
        danger: color('danger', [0.86, 0.15, 0.15]),
        info: color('info', [0.01, 0.52, 0.78]),
        bg: color('bg', [0.96, 0.96, 0.97]),
        surface: color('surface', [1, 1, 1]),
        surface2: color('surface-2', [0.97, 0.98, 0.98]),
        border: color('border', [0.89, 0.9, 0.92]),
        text: color('text', [0.07, 0.09, 0.15]),
        muted: color('muted', [0.42, 0.45, 0.5]),
    };
}

/**
 * A 3D stage in an element: renderer, camera with orbit / pinch controls,
 * soft studio lighting with shadows, picking by tap, and hotspots (HTML
 * markers that follow points in the scene, so they stay sharp, translatable
 * and clickable). It only draws when something changed, to spare tablets'
 * batteries.
 */
export function createStage(el, { onPick = null, onHover = null, fov = 40 } = {}) {
    const theme = readTheme();
    const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'high-performance' });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = theme.dark ? 0.95 : 1.05;
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    renderer.domElement.style.display = 'block';
    renderer.domElement.style.touchAction = 'none';
    el.appendChild(renderer.domElement);

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(fov, 1, 0.1, 400);
    camera.position.set(0, 18, 18);

    const controls = new OrbitControls(camera, renderer.domElement);
    controls.enableDamping = true;
    controls.dampingFactor = 0.08;
    controls.maxPolarAngle = Math.PI * 0.46; // never under the floor
    controls.minDistance = 4;
    controls.maxDistance = 80;
    controls.screenSpacePanning = false;
    controls.zoomToCursor = true;

    // Lighting: sky/ground fill, a warm key light with soft shadows, a cool rim.
    scene.add(new THREE.HemisphereLight(0xffffff, theme.dark ? 0x1a1f2b : 0xd9dde5, theme.dark ? 1.1 : 1.6));
    const key = new THREE.DirectionalLight(0xfff4e6, theme.dark ? 1.6 : 2.2);
    key.position.set(-10, 22, 14);
    key.castShadow = true;
    key.shadow.mapSize.set(2048, 2048);
    key.shadow.bias = -0.0004;
    key.shadow.normalBias = 0.02;
    key.shadow.radius = 4;
    scene.add(key);
    const rim = new THREE.DirectionalLight(0xdbe8ff, 0.6);
    rim.position.set(12, 10, -14);
    scene.add(rim);

    // Hotspot layer over the canvas.
    const layer = document.createElement('div');
    layer.className = 'stage-hotspots';
    Object.assign(layer.style, { position: 'absolute', inset: '0', pointerEvents: 'none', overflow: 'hidden' });
    if (getComputedStyle(el).position === 'static') el.style.position = 'relative';
    el.appendChild(layer);
    const hotspots = new Map();

    let width = 1;
    let height = 1;
    let dirty = true;
    let frame = 0;
    let tween = null;
    const animators = new Set();
    const pickables = [];

    function resize() {
        width = Math.max(1, el.clientWidth);
        height = Math.max(1, el.clientHeight);
        renderer.setSize(width, height, false);
        renderer.domElement.style.width = `${width}px`;
        renderer.domElement.style.height = `${height}px`;
        camera.aspect = width / height;
        camera.updateProjectionMatrix();
        dirty = true;
    }
    const observer = new ResizeObserver(resize);
    observer.observe(el);
    resize();

    const v = new THREE.Vector3();
    function placeHotspots() {
        for (const h of hotspots.values()) {
            v.copy(h.position).project(camera);
            const behind = v.z > 1;
            const x = (v.x * 0.5 + 0.5) * width;
            const y = (-v.y * 0.5 + 0.5) * height;
            const off = behind || x < -80 || x > width + 80 || y < -80 || y > height + 80;
            h.el.style.display = off ? 'none' : '';
            if (off) continue;
            h.el.style.transform = `translate(${x}px, ${y}px) translate(-50%, -100%)`;
            // Nearer markers sit on top of farther ones.
            h.el.style.zIndex = String(1000 - Math.round(v.z * 1000));
        }
    }

    function loop(time) {
        frame = requestAnimationFrame(loop);
        if (document.visibilityState === 'hidden') return;
        if (tween) {
            const t = Math.max(0, Math.min(1, (performance.now() - tween.start) / tween.duration));
            const k = easeInOut(t);
            camera.position.set(lerp(tween.from.x, tween.to.x, k), lerp(tween.from.y, tween.to.y, k), lerp(tween.from.z, tween.to.z, k));
            controls.target.set(lerp(tween.fromTarget.x, tween.target.x, k), lerp(tween.fromTarget.y, tween.target.y, k), lerp(tween.fromTarget.z, tween.target.z, k));
            if (t >= 1) tween = null;
            dirty = true;
        }
        if (controls.update()) dirty = true;
        if (animators.size) {
            for (const fn of animators) fn(time / 1000);
            dirty = true;
        }
        if (!dirty) return;
        dirty = false;
        renderer.render(scene, camera);
        placeHotspots();
    }
    controls.addEventListener('change', () => (dirty = true));
    frame = requestAnimationFrame(loop);

    // Picking: a tap (not a drag) on an object with userData.pick.
    const raycaster = new THREE.Raycaster();
    const pointer = new THREE.Vector2();
    let down = null;
    function hit(e) {
        const r = renderer.domElement.getBoundingClientRect();
        pointer.set(((e.clientX - r.left) / r.width) * 2 - 1, -((e.clientY - r.top) / r.height) * 2 + 1);
        raycaster.setFromCamera(pointer, camera);
        for (const i of raycaster.intersectObjects(pickables, true)) {
            let o = i.object;
            while (o && o.userData.pick === undefined) o = o.parent;
            if (o) return o.userData.pick;
        }
        return null;
    }
    const onDown = (e) => (down = { x: e.clientX, y: e.clientY });
    const onUp = (e) => {
        if (down && Math.hypot(e.clientX - down.x, e.clientY - down.y) < 6) {
            const picked = hit(e);
            if (picked !== null) onPick?.(picked);
        }
        down = null;
    };
    let hovered = null;
    let hoverWait = 0;
    const onMove = (e) => {
        if (!onHover || e.pointerType === 'touch' || e.buttons) return;
        const now = performance.now();
        if (now - hoverWait < 40) return;
        hoverWait = now;
        const picked = hit(e);
        if (picked !== hovered) {
            hovered = picked;
            renderer.domElement.style.cursor = picked !== null ? 'pointer' : '';
            onHover(picked);
            dirty = true;
        }
    };
    renderer.domElement.addEventListener('pointerdown', onDown);
    renderer.domElement.addEventListener('pointerup', onUp);
    renderer.domElement.addEventListener('pointermove', onMove);

    const stage = {
        THREE,
        scene,
        camera,
        controls,
        renderer,
        theme,
        layer,
        invalidate() {
            dirty = true;
        },
        /** Marks an object as tappable: onPick gets `value`. */
        pickable(object, value) {
            object.userData.pick = value;
            pickables.push(object);
            return object;
        },
        clearPickables() {
            pickables.length = 0;
        },
        /** An HTML marker at a point of the scene (world x, y, z). */
        addHotspot(id, element, position) {
            stage.removeHotspot(id);
            Object.assign(element.style, { position: 'absolute', left: '0', top: '0', pointerEvents: 'auto' });
            // Elements that a component renders itself stay where they are; the stage only moves them.
            const owned = !element.parentNode;
            if (owned) layer.appendChild(element);
            hotspots.set(id, { el: element, owned, position: new THREE.Vector3(position.x, position.y, position.z) });
            dirty = true;
            return element;
        },
        removeHotspot(id) {
            const h = hotspots.get(id);
            if (h?.owned) h.el.remove();
            hotspots.delete(id);
        },
        clearHotspots() {
            for (const id of [...hotspots.keys()]) stage.removeHotspot(id);
        },
        /** fn(seconds) every frame while registered; returns the function that stops it. */
        animate(fn) {
            animators.add(fn);
            return () => animators.delete(fn);
        },
        /** Moves the camera smoothly to look at `target` from a distance and angle. */
        flyTo(target, { distance = null, polar = 0.9, azimuth = null, duration = 700 } = {}) {
            const t = new THREE.Vector3(target.x, target.y ?? 0, target.z);
            const offset = camera.position.clone().sub(controls.target);
            const sph = new THREE.Spherical().setFromVector3(offset);
            sph.radius = distance ?? sph.radius;
            sph.phi = Math.min(controls.maxPolarAngle, polar);
            if (azimuth !== null) sph.theta = azimuth;
            const to = new THREE.Vector3().setFromSpherical(sph).add(t);
            tween = { start: performance.now(), duration: Math.max(1, matchMedia('(prefers-reduced-motion: reduce)').matches ? 1 : duration), from: camera.position.clone(), to, fromTarget: controls.target.clone(), target: t };
        },
        /** Shows a width × depth area whole, from the front (or from above). */
        frame(widthUnits, depthUnits, { top = false, duration = 700 } = {}) {
            const d = fitDistance(widthUnits, depthUnits * (top ? 1 : 0.8), fov, camera.aspect, top ? 1.12 : 1.22) + (top ? 0 : 3);
            stage.flyTo({ x: 0, y: 0, z: 0 }, { distance: d, polar: top ? 0.001 : 0.82, azimuth: 0, duration });
        },
        zoom(factor) {
            const offset = camera.position.clone().sub(controls.target).multiplyScalar(factor);
            const len = THREE.MathUtils.clamp(offset.length(), controls.minDistance, controls.maxDistance);
            camera.position.copy(controls.target).add(offset.setLength(len));
            dirty = true;
        },
        setAutoRotate(on) {
            controls.autoRotate = on;
            controls.autoRotateSpeed = 0.6;
            dirty = true;
        },
        /** Shadow area for a plan of this size. */
        fitShadows(size) {
            const c = key.shadow.camera;
            c.left = -size;
            c.right = size;
            c.top = size;
            c.bottom = -size;
            c.far = 80;
            c.updateProjectionMatrix();
        },
        dispose() {
            cancelAnimationFrame(frame);
            observer.disconnect();
            controls.dispose();
            renderer.domElement.removeEventListener('pointerdown', onDown);
            renderer.domElement.removeEventListener('pointerup', onUp);
            renderer.domElement.removeEventListener('pointermove', onMove);
            disposeTree(scene);
            renderer.dispose();
            renderer.domElement.remove();
            layer.remove();
        },
    };
    return stage;
}

/** Frees the GPU memory of everything under an object. */
export function disposeTree(root) {
    root.traverse((o) => {
        o.geometry?.dispose?.();
        const mats = Array.isArray(o.material) ? o.material : o.material ? [o.material] : [];
        for (const m of mats) {
            for (const value of Object.values(m)) if (value?.isTexture) value.dispose();
            m.dispose();
        }
    });
}

/** A soft round glow texture (for the light under a table whose food is ready). */
export function glowTexture(size = 128) {
    const c = document.createElement('canvas');
    c.width = c.height = size;
    const g = c.getContext('2d');
    const grad = g.createRadialGradient(size / 2, size / 2, 0, size / 2, size / 2, size / 2);
    grad.addColorStop(0, 'rgba(255,255,255,1)');
    grad.addColorStop(0.45, 'rgba(255,255,255,0.45)');
    grad.addColorStop(1, 'rgba(255,255,255,0)');
    g.fillStyle = grad;
    g.fillRect(0, 0, size, size);
    const tex = new THREE.CanvasTexture(c);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
}

/** A subtle wood-like / tiled floor texture drawn on a canvas (no image files). */
export function floorTexture(theme, cols, rows, { tile = 2 } = {}) {
    const px = 64;
    const c = document.createElement('canvas');
    c.width = cols * px;
    c.height = rows * px;
    const g = c.getContext('2d');
    const base = theme.dark ? [34, 40, 54] : [236, 232, 225];
    g.fillStyle = `rgb(${base.join(',')})`;
    g.fillRect(0, 0, c.width, c.height);
    // Tiles with a faint, deterministic variation.
    for (let y = 0; y < rows; y += tile) {
        for (let x = 0; x < cols; x += tile) {
            const n = ((x * 73856093) ^ (y * 19349663)) % 7;
            const d = (n - 3) * (theme.dark ? 1.5 : 2);
            g.fillStyle = `rgb(${base.map((b) => Math.round(b + d)).join(',')})`;
            g.fillRect(x * px + 1, y * px + 1, tile * px - 2, tile * px - 2);
        }
    }
    const tex = new THREE.CanvasTexture(c);
    tex.colorSpace = THREE.SRGBColorSpace;
    tex.anisotropy = 4;
    return tex;
}

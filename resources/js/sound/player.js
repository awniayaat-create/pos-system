import { notesFor } from './cues';

const DEVICE_KEY = 'pos.sound';

/**
 * Sound preferences: the shop's defaults (Admin → Settings → Sound) with this
 * device's own choice on top (a cashier can mute one noisy till).
 */
export function mergePrefs(shop = {}, device = {}) {
    const base = { enabled: true, volume: 60, theme: 'classic', keys: false, ...stripNull(shop) };
    const merged = { ...base, ...stripNull(device) };
    merged.volume = Math.max(0, Math.min(100, Number(merged.volume) || 0));
    merged.enabled = !!merged.enabled;
    merged.keys = !!merged.keys;
    return merged;
}

function stripNull(o) {
    return Object.fromEntries(Object.entries(o ?? {}).filter(([, v]) => v !== null && v !== undefined));
}

export function readDevicePrefs(storage = globalThis.localStorage) {
    try {
        return JSON.parse(storage?.getItem(DEVICE_KEY) ?? 'null') ?? {};
    } catch {
        return {};
    }
}

export function writeDevicePrefs(prefs, storage = globalThis.localStorage) {
    try {
        if (prefs && Object.keys(prefs).length) storage?.setItem(DEVICE_KEY, JSON.stringify(prefs));
        else storage?.removeItem(DEVICE_KEY);
    } catch {
        // private mode: the choice lasts until the page closes
    }
}

/**
 * Plays cues through one shared AudioContext. Browsers only allow sound after
 * a user gesture, so the context is created (or resumed) lazily and every
 * failure is silent: a sound never breaks a sale.
 */
export class SoundPlayer {
    constructor({ prefs = {}, createContext = defaultContext, now = () => Date.now() } = {}) {
        this.prefs = mergePrefs(prefs);
        this.createContext = createContext;
        this.now = now;
        this.ctx = null;
        this.last = {};
        this.noiseBuffer = null;
    }

    configure(prefs) {
        this.prefs = mergePrefs(prefs);
    }

    context() {
        if (!this.ctx) this.ctx = this.createContext();
        if (this.ctx?.state === 'suspended') this.ctx.resume?.().catch?.(() => {});
        return this.ctx;
    }

    /**
     * Plays a cue. Returns false when nothing was played (muted, key clicks off,
     * the same cue a moment ago, or no audio on this device).
     */
    play(name, { force = false } = {}) {
        const p = this.prefs;
        if (!force && (!p.enabled || p.volume <= 0)) return false;
        if (!force && name === 'tap' && !p.keys) return false;
        // A scanner firing twice or a burst of toasts: one sound per cue per 60 ms.
        const t = this.now();
        if (this.last[name] && t - this.last[name] < 60) return false;
        this.last[name] = t;

        const notes = notesFor(name, p.theme);
        if (!notes.length) return false;
        try {
            const ctx = this.context();
            if (!ctx) return false;
            const master = ctx.createGain();
            // A perceptual curve: 50% sounds like half as loud.
            master.gain.value = Math.pow((force ? Math.max(p.volume, 40) : p.volume) / 100, 2) * 0.6;
            master.connect(ctx.destination);
            const start = ctx.currentTime + 0.005;
            for (const n of notes) this.note(ctx, master, n, start);
            return true;
        } catch {
            return false;
        }
    }

    note(ctx, out, n, start) {
        const t0 = start + n.at;
        const t1 = t0 + n.d;
        const env = ctx.createGain();
        // Quick attack, exponential release: no clicks, sounds like a real speaker.
        env.gain.setValueAtTime(0.0001, t0);
        env.gain.exponentialRampToValueAtTime(n.gain, t0 + Math.min(0.008, n.d / 4));
        env.gain.exponentialRampToValueAtTime(0.0001, t1);
        env.connect(out);

        let src;
        if (n.wave === 'noise') {
            src = ctx.createBufferSource();
            src.buffer = this.noise(ctx);
            const filter = ctx.createBiquadFilter();
            filter.type = 'lowpass';
            filter.frequency.value = n.f * 6;
            src.connect(filter).connect(env);
        } else {
            src = ctx.createOscillator();
            src.type = n.wave;
            src.frequency.setValueAtTime(n.f, t0);
            if (n.to) src.frequency.exponentialRampToValueAtTime(n.to, t1);
            src.connect(env);
        }
        src.start(t0);
        src.stop(t1 + 0.02);
    }

    noise(ctx) {
        if (this.noiseBuffer) return this.noiseBuffer;
        const length = Math.floor(ctx.sampleRate * 0.2);
        const buffer = ctx.createBuffer(1, length, ctx.sampleRate);
        const data = buffer.getChannelData(0);
        for (let i = 0; i < length; i++) data[i] = (Math.random() * 2 - 1) * (1 - i / length);
        this.noiseBuffer = buffer;
        return buffer;
    }
}

function defaultContext() {
    const Ctx = globalThis.AudioContext || globalThis.webkitAudioContext;
    return Ctx ? new Ctx() : null;
}

/** Which cue a toast plays (so every error on any screen is heard). */
export function cueForToast(type) {
    return { error: 'error', warning: 'warning', success: 'success' }[type] ?? null;
}

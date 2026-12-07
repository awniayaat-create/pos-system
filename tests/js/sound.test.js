import { describe, expect, it, vi } from 'vitest';
import { CUE_NAMES, CUES, THEMES, cueLength, notesFor } from '@/sound/cues';
import { SoundPlayer, cueForToast, mergePrefs, readDevicePrefs, writeDevicePrefs } from '@/sound/player';
import { wireSounds } from '@modules/Orders/resources/js/pos/sounds';

/** A stand-in AudioContext that records what was played. */
function fakeContext() {
    const param = () => ({ value: 0, setValueAtTime: vi.fn(), exponentialRampToValueAtTime: vi.fn() });
    const node = (extra = {}) => ({ connect: vi.fn((n) => n), ...extra });
    const ctx = {
        state: 'running',
        currentTime: 0,
        sampleRate: 8000,
        destination: {},
        oscillators: [],
        sources: [],
        gains: [],
        createGain: () => {
            const g = node({ gain: param() });
            ctx.gains.push(g);
            return g;
        },
        createOscillator: () => {
            const o = node({ type: 'sine', frequency: param(), start: vi.fn(), stop: vi.fn() });
            ctx.oscillators.push(o);
            return o;
        },
        createBufferSource: () => {
            const s = node({ buffer: null, start: vi.fn(), stop: vi.fn() });
            ctx.sources.push(s);
            return s;
        },
        createBiquadFilter: () => node({ type: '', frequency: param() }),
        createBuffer: (_c, length) => ({ getChannelData: () => new Float32Array(length) }),
    };
    return ctx;
}

describe('cues', () => {
    it('has the sounds a register needs', () => {
        for (const name of ['scan', 'add', 'remove', 'error', 'warning', 'paid', 'drawer', 'notify', 'tap', 'success']) {
            expect(CUE_NAMES).toContain(name);
        }
    });

    it('keeps every note playable and short', () => {
        for (const theme of Object.keys(THEMES)) {
            for (const name of CUE_NAMES) {
                for (const n of notesFor(name, theme)) {
                    expect(n.f).toBeGreaterThan(20);
                    expect(n.f).toBeLessThan(8000);
                    expect(n.d).toBeGreaterThan(0);
                    expect(n.gain).toBeGreaterThan(0);
                    expect(n.gain).toBeLessThanOrEqual(1);
                }
                // A cashier hears hundreds of these a day: none lasts over a second.
                expect(cueLength(name, theme)).toBeLessThan(1);
            }
        }
    });

    it('changes the timbre with the theme', () => {
        expect(notesFor('add', 'soft')[0].f).toBeLessThan(notesFor('add', 'classic')[0].f);
        expect(notesFor('add', 'digital').every((n) => n.wave === 'square')).toBe(true);
        expect(notesFor('scan', 'nope')).toEqual(notesFor('scan', 'classic'));
        expect(notesFor('nope')).toEqual([]);
        expect(notesFor('drawer')[0].wave).toBe('noise');
        expect(CUES.paid.length).toBe(3);
    });
});

describe('preferences', () => {
    it('puts the device choice over the shop defaults', () => {
        expect(mergePrefs()).toEqual({ enabled: true, volume: 60, theme: 'classic', keys: false });
        expect(mergePrefs({ volume: 30, theme: 'soft' }, { volume: 90 })).toMatchObject({ volume: 90, theme: 'soft' });
        expect(mergePrefs({ enabled: true }, { enabled: false }).enabled).toBe(false);
        expect(mergePrefs({ volume: 300 }).volume).toBe(100);
        expect(mergePrefs({ volume: null }).volume).toBe(60);
    });

    it('keeps the device choice in storage', () => {
        const store = new Map();
        const storage = { getItem: (k) => store.get(k) ?? null, setItem: (k, v) => store.set(k, v), removeItem: (k) => store.delete(k) };
        writeDevicePrefs({ volume: 10 }, storage);
        expect(readDevicePrefs(storage)).toEqual({ volume: 10 });
        writeDevicePrefs({}, storage);
        expect(readDevicePrefs(storage)).toEqual({});
        expect(readDevicePrefs({ getItem: () => '{bad' })).toEqual({});
    });

    it('maps toasts to sounds', () => {
        expect(cueForToast('error')).toBe('error');
        expect(cueForToast('warning')).toBe('warning');
        expect(cueForToast('info')).toBeNull();
    });
});

describe('player', () => {
    it('plays a cue as notes', () => {
        const ctx = fakeContext();
        const player = new SoundPlayer({ createContext: () => ctx });
        expect(player.play('paid')).toBe(true);
        expect(ctx.oscillators).toHaveLength(3);
        expect(ctx.oscillators[0].start).toHaveBeenCalled();
        expect(player.play('drawer', { force: true })).toBe(true);
        expect(ctx.sources).toHaveLength(1);
    });

    it('stays quiet when muted, at zero volume, or for key clicks that are off', () => {
        const ctx = fakeContext();
        const player = new SoundPlayer({ prefs: { enabled: false }, createContext: () => ctx });
        expect(player.play('scan')).toBe(false);
        player.configure({ volume: 0 });
        expect(player.play('scan')).toBe(false);
        player.configure({});
        expect(player.play('tap')).toBe(false);
        player.configure({ keys: true });
        expect(player.play('tap')).toBe(true);
        // The test buttons play even when muted.
        player.configure({ enabled: false });
        expect(player.play('notify', { force: true })).toBe(true);
    });

    it('scales the loudness with the volume', () => {
        const loud = fakeContext();
        new SoundPlayer({ prefs: { volume: 100 }, createContext: () => loud }).play('scan');
        const quiet = fakeContext();
        new SoundPlayer({ prefs: { volume: 20 }, createContext: () => quiet }).play('scan');
        expect(quiet.gains[0].gain.value).toBeLessThan(loud.gains[0].gain.value);
    });

    it('plays a burst of the same cue once', () => {
        let now = 1000;
        const ctx = fakeContext();
        const player = new SoundPlayer({ createContext: () => ctx, now: () => now });
        expect(player.play('scan')).toBe(true);
        expect(player.play('scan')).toBe(false);
        now += 100;
        expect(player.play('scan')).toBe(true);
    });

    it('never throws without audio', () => {
        expect(new SoundPlayer({ createContext: () => null }).play('scan')).toBe(false);
        expect(new SoundPlayer({ createContext: () => { throw new Error('blocked'); } }).play('scan')).toBe(false);
    });
});

describe('cashier screen sounds', () => {
    /** A store that only knows $onAction, like Pinia's. */
    function fakeStore() {
        const listeners = [];
        const store = {
            orders: [{ uid: 'a', lines: [{}] }],
            currentUid: 'a',
            $onAction: (fn) => {
                listeners.push(fn);
                return () => listeners.splice(listeners.indexOf(fn), 1);
            },
            run(name, args, result, inner) {
                const afters = [];
                for (const fn of listeners) fn({ name, args, after: (cb) => afters.push(cb), onError: () => {} });
                inner?.();
                afters.forEach((cb) => cb(result));
            },
        };
        return store;
    }

    it('plays scan for a scan and add for a tap on the grid', () => {
        const store = fakeStore();
        const sound = { play: vi.fn() };
        wireSounds(store, sound);
        store.run('scan', ['123'], { key: 'x' }, () => store.run('addProduct', [{}], { key: 'x' }));
        expect(sound.play.mock.calls.map((c) => c[0])).toEqual(['scan']);
        store.run('addProduct', [{}], { key: 'y' });
        expect(sound.play).toHaveBeenLastCalledWith('add');
        sound.play.mockClear();
        store.run('scan', ['999'], null);
        expect(sound.play).not.toHaveBeenCalled(); // the toast plays the error
    });

    it('plays paid once, not remove for the order the payment closes', () => {
        const store = fakeStore();
        const sound = { play: vi.fn() };
        wireSounds(store, sound);
        store.run('pay', [[]], { number: '1' }, () => store.run('discardOrder', ['a']));
        expect(sound.play.mock.calls.map((c) => c[0])).toEqual(['paid']);
        store.run('discardOrder', []);
        expect(sound.play).toHaveBeenLastCalledWith('remove');
    });

    it('stops listening', () => {
        const store = fakeStore();
        const sound = { play: vi.fn() };
        const stop = wireSounds(store, sound);
        stop();
        store.run('removeLine', [{}]);
        expect(sound.play).not.toHaveBeenCalled();
    });
});

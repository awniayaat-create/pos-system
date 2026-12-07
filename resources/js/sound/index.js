import { reactive } from 'vue';
import { SoundPlayer, cueForToast, mergePrefs, readDevicePrefs, writeDevicePrefs } from './player';

export { CUE_NAMES, THEMES } from './cues';

/**
 * The app's one sound player. Pages call `sound.play('scan')`; the shop's
 * defaults come from the shared `app.sound` prop (see useSound), this device's
 * choice from localStorage.
 */
const player = new SoundPlayer();
const state = reactive({ shop: {}, device: readDevicePrefs(), prefs: mergePrefs() });
let listening = false;

function apply() {
    state.prefs = mergePrefs(state.shop, state.device);
    player.configure(state.prefs);
}

export const sound = {
    state,
    play: (name, options) => player.play(name, options),
    /** The shop's defaults, from the server. */
    setShop(shop) {
        state.shop = shop ?? {};
        apply();
    },
    /** This device's choice (a partial object), or null to follow the shop again. */
    setDevice(prefs) {
        state.device = prefs ? { ...state.device, ...prefs } : {};
        writeDevicePrefs(state.device);
        apply();
    },
    /** Toasts (window 'toast' events) play their sound: errors are heard on every screen. */
    listen() {
        if (listening || typeof window === 'undefined') return;
        listening = true;
        window.addEventListener('toast', (e) => {
            const cue = e.detail?.sound ?? cueForToast(e.detail?.type);
            if (cue) player.play(cue);
        });
    },
};
apply();

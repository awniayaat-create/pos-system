/**
 * The cashier's sounds, as notes drawn by the Web Audio API: no audio files,
 * so they work offline and weigh nothing. A cue is a list of notes:
 *   { at: start (s), f: frequency (Hz), to?: glide to (Hz), d: duration (s),
 *     wave?: sine|square|triangle|sawtooth, gain?: 0..1, noise?: true (a click / clunk) }
 * A theme changes the timbre (wave and pitch) of the same cues.
 */
export const CUES = {
    // A barcode was read: the short bright beep of a scanner.
    scan: [{ at: 0, f: 1760, d: 0.07, wave: 'square', gain: 0.35 }],
    // An item went into the cart (from the grid): a light rising "pop".
    add: [{ at: 0, f: 660, to: 990, d: 0.06, gain: 0.5 }],
    // An item or an order was taken out: a falling tone.
    remove: [{ at: 0, f: 620, to: 360, d: 0.1, gain: 0.45 }],
    // A key on the numpad or a button: a tiny tick.
    tap: [{ at: 0, f: 2400, d: 0.015, wave: 'triangle', gain: 0.25 }],
    // Something is wrong (unknown barcode, refused): two low buzzes.
    error: [
        { at: 0, f: 196, d: 0.13, wave: 'square', gain: 0.4 },
        { at: 0.17, f: 165, d: 0.18, wave: 'square', gain: 0.4 },
    ],
    // Look at this (sold out, scale moving): two mid tones.
    warning: [
        { at: 0, f: 587, d: 0.1, wave: 'triangle', gain: 0.5 },
        { at: 0.14, f: 587, d: 0.1, wave: 'triangle', gain: 0.5 },
    ],
    // Paid: a rising major chord, like a till ringing up.
    paid: [
        { at: 0, f: 1047, d: 0.16, gain: 0.45 },
        { at: 0.09, f: 1319, d: 0.16, gain: 0.45 },
        { at: 0.18, f: 1568, d: 0.35, gain: 0.5 },
    ],
    // The cash drawer opens: a mechanical clunk and a small bell.
    drawer: [
        { at: 0, f: 140, d: 0.09, noise: true, gain: 0.6 },
        { at: 0.08, f: 2093, d: 0.4, gain: 0.25 },
    ],
    // Something arrived (kitchen ticket, food ready, delivery order): a two-tone bell.
    notify: [
        { at: 0, f: 1319, d: 0.25, gain: 0.45 },
        { at: 0.22, f: 988, d: 0.45, gain: 0.45 },
    ],
    // A generic success (saved, approved).
    success: [
        { at: 0, f: 880, d: 0.09, gain: 0.4 },
        { at: 0.08, f: 1319, d: 0.16, gain: 0.4 },
    ],
};

export const THEMES = {
    // Close to a real register: square beeps for the scanner, clean sines for the rest.
    classic: { wave: null, pitch: 1, gain: 1 },
    // Rounder and lower, for quiet shops and cafés.
    soft: { wave: 'sine', pitch: 0.8, gain: 0.8 },
    // A small digital chip: everything is a square wave, an octave up.
    digital: { wave: 'square', pitch: 1.5, gain: 0.6 },
};

export const CUE_NAMES = Object.keys(CUES);

/** The notes to play for a cue in a theme (unknown cue → none, unknown theme → classic). */
export function notesFor(name, theme = 'classic') {
    const notes = CUES[name];
    if (!notes) return [];
    const th = THEMES[theme] ?? THEMES.classic;
    return notes.map((n) => ({
        at: n.at,
        d: n.d,
        f: n.f * (n.noise ? 1 : th.pitch),
        to: n.to ? n.to * th.pitch : null,
        wave: n.noise ? 'noise' : th.wave ?? n.wave ?? 'sine',
        gain: Math.min(1, (n.gain ?? 0.5) * th.gain),
    }));
}

/** How long a cue lasts, in seconds. */
export function cueLength(name, theme = 'classic') {
    return notesFor(name, theme).reduce((end, n) => Math.max(end, n.at + n.d), 0);
}

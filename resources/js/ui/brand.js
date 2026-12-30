// Turns the shop's brand colour (#rrggbb) into the --brand-* values of tokens.css: the colour itself, a lighter
// one that can be read at night, a deeper one for the wall at night, and the text and spark that go on them.
const WHITE = [255, 255, 255];
const INK = [17, 24, 58];
const GOLD = [255, 198, 41];
const NIGHT_SURFACE = [20, 26, 51];

const channel = (v) => ((v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4);
const luminance = ([r, g, b]) => 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
export function contrast(a, b) {
    const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return (hi + 0.05) / (lo + 0.05);
}
const mix = (a, b, amount) => a.map((v, i) => Math.round(v + (b[i] - v) * amount));
// White reads as the brand's own text, so it is kept until it really gets weak.
const textOn = (rgb) => (contrast(rgb, WHITE) >= 3 ? WHITE : INK);

function toHsl(rgb) {
    const [r, g, b] = rgb.map((v) => v / 255);
    const max = Math.max(r, g, b);
    const d = max - Math.min(r, g, b);
    const l = max - d / 2;
    if (!d) return [0, 0, l];
    const h = max === r ? ((g - b) / d + 6) % 6 : max === g ? (b - r) / d + 2 : (r - g) / d + 4;
    return [h * 60, d / (1 - Math.abs(2 * l - 1)), l];
}
const fromHsl = (h, s, l) =>
    [0, 8, 4].map((n) => {
        const k = (n + h / 30) % 12;
        return Math.round(255 * (l - s * Math.min(l, 1 - l) * Math.max(-1, Math.min(k - 3, 9 - k, 1))));
    });

export function brandPalette(hex) {
    if (!hex || !/^#[0-9a-f]{6}$/i.test(hex)) return null;
    const n = parseInt(hex.slice(1), 16);
    const brand = [(n >> 16) & 255, (n >> 8) & 255, n & 255];

    // Lighter in the same hue and livelier, so cobalt turns electric and not lavender.
    const [h, sat, l] = toHsl(brand);
    let night = brand;
    for (let i = 1; contrast(night, NIGHT_SURFACE) < 4.3 && i <= 25; i++) night = fromHsl(h, Math.min(1, sat * 1.35), Math.min(1, l + i * 0.04));

    // Deep enough for white text, whatever the brand is.
    let deep = mix(brand, [0, 0, 0], 0.27);
    for (let i = 6; contrast(deep, WHITE) < 7 && i <= 18; i++) deep = mix(brand, [0, 0, 0], i * 0.05);

    const fg = textOn(brand);
    return {
        brand, 'brand-fg': fg, 'brand-night': night, 'brand-night-fg': textOn(night), 'brand-deep': deep, 'brand-spark': contrast(brand, GOLD) >= 2.5 ? GOLD : fg,
        'brand-soft': mix(brand, WHITE, 0.15), 'brand-muted': mix(fg, brand, 0.2), 'brand-deep-soft': mix(deep, WHITE, 0.15),
    };
}

export function applyBrandColor(hex) {
    const palette = brandPalette(hex);
    if (!palette) return;
    for (const [name, rgb] of Object.entries(palette)) document.documentElement.style.setProperty(`--${name}`, rgb.join(' '));
}

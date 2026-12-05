// Sets the --color-primary token from the shop's brand colour (#rrggbb).
export function applyBrandColor(hex) {
    if (!hex || !/^#[0-9a-f]{6}$/i.test(hex)) return;
    const n = parseInt(hex.slice(1), 16);
    const rgb = [(n >> 16) & 255, (n >> 8) & 255, n & 255];
    document.documentElement.style.setProperty('--color-primary', rgb.join(' '));
    // Dark text on light brand colours, white on dark ones.
    const luminance = (0.299 * rgb[0] + 0.587 * rgb[1] + 0.114 * rgb[2]) / 255;
    document.documentElement.style.setProperty('--color-primary-fg', luminance > 0.65 ? '17 24 39' : '255 255 255');
}

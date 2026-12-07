/**
 * Barcodes drawn by the browser: EAN-13, EAN-8, UPC-A and Code 128, as runs of
 * module widths. Nothing is fetched; the printer only gets dots.
 *
 * encode(code, kind) → { kind, modules: '1010…', text, guards: Set<index> } or null.
 */

const L = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];
const G = ['0100111', '0110011', '0011011', '0100001', '0011101', '0111001', '0000101', '0010001', '0001001', '0010111'];
const R = ['1110010', '1100110', '1101100', '1000010', '1011100', '1001110', '1010000', '1000100', '1001000', '1110100'];
const PARITY = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'];

/** GS1 check digit for EAN-8/12/13 bodies (weights 3,1 from the right). */
export function gs1Check(body) {
    let sum = 0;
    for (let i = 0; i < body.length; i++) sum += Number(body[body.length - 1 - i]) * (i % 2 === 0 ? 3 : 1);
    return (10 - (sum % 10)) % 10;
}

const valid = (code, len) => new RegExp(`^\\d{${len}}$`).test(code) && gs1Check(code.slice(0, -1)) === Number(code.at(-1));

function guards(...ranges) {
    const set = new Set();
    for (const [from, len] of ranges) for (let i = 0; i < len; i++) set.add(from + i);
    return set;
}

export function ean13(code) {
    if (/^\d{12}$/.test(code)) code += gs1Check(code);
    if (!valid(code, 13)) return null;
    const parity = PARITY[Number(code[0])];
    let m = '101';
    for (let i = 1; i <= 6; i++) m += (parity[i - 1] === 'L' ? L : G)[Number(code[i])];
    m += '01010';
    for (let i = 7; i <= 12; i++) m += R[Number(code[i])];
    m += '101';
    return { kind: 'ean13', modules: m, text: code, guards: guards([0, 3], [45, 5], [92, 3]) };
}

export function ean8(code) {
    if (/^\d{7}$/.test(code)) code += gs1Check(code);
    if (!valid(code, 8)) return null;
    let m = '101';
    for (let i = 0; i < 4; i++) m += L[Number(code[i])];
    m += '01010';
    for (let i = 4; i < 8; i++) m += R[Number(code[i])];
    m += '101';
    return { kind: 'ean8', modules: m, text: code, guards: guards([0, 3], [31, 5], [64, 3]) };
}

/** UPC-A is EAN-13 with a leading 0. */
export function upca(code) {
    if (!valid(code, 12)) return null;
    const e = ean13(`0${code}`);
    return e && { ...e, kind: 'upca', text: code };
}

// Code 128: bar/space widths of the 107 symbols (103–105 start A/B/C, 106 stop).
const C128 = ('212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 '
    + '123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 '
    + '111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 '
    + '231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 '
    + '141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 '
    + '124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 '
    + '311141 411131 211412 211214 211232 2331112').split(' ');

function widthsToModules(widths) {
    let m = '';
    [...widths].forEach((w, i) => (m += (i % 2 === 0 ? '1' : '0').repeat(Number(w))));
    return m;
}

/** Code 128 symbol values for text: set C for digit pairs, set B for the rest. */
export function code128Values(text) {
    if (!text || ![...text].every((c) => c.charCodeAt(0) >= 32 && c.charCodeAt(0) <= 126)) return null;
    const values = [];
    let set = null;
    let i = 0;
    const digitsAt = (k) => { let n = 0; while (k + n < text.length && /\d/.test(text[k + n])) n++; return n; };
    while (i < text.length) {
        const run = digitsAt(i);
        // Set C pays off for 4+ digits (or a whole all-digit text of 2+).
        if (run >= 4 || (run >= 2 && run === text.length - i && set !== 'B')) {
            const pairs = Math.floor(run / 2);
            if (set !== 'C') values.push(set === null ? 105 : 99), (set = 'C');
            for (let p = 0; p < pairs; p++, i += 2) values.push(Number(text.slice(i, i + 2)));
            continue;
        }
        if (set !== 'B') values.push(set === null ? 104 : 100), (set = 'B');
        values.push(text.charCodeAt(i) - 32);
        i++;
    }
    const check = values.reduce((sum, v, k) => sum + v * (k === 0 ? 1 : k), 0) % 103;
    return [...values, check, 106];
}

export function code128(text) {
    const values = code128Values(String(text ?? ''));
    if (!values) return null;
    return { kind: 'code128', modules: values.map((v) => widthsToModules(C128[v])).join(''), text: String(text), guards: new Set() };
}

/** The best barcode for a code: EAN when the digits allow, else Code 128. `kind` forces one. */
export function encode(code, kind = 'auto') {
    code = String(code ?? '').trim();
    if (!code) return null;
    if (kind === 'ean13') return ean13(code) ?? code128(code);
    if (kind === 'ean8') return ean8(code) ?? ean13(code) ?? code128(code);
    if (kind === 'code128') return code128(code);
    if (/^\d+$/.test(code)) {
        if (code.length === 13 && valid(code, 13)) return ean13(code);
        if (code.length === 8 && valid(code, 8)) return ean8(code);
        if (code.length === 12 && valid(code, 12)) return upca(code);
    }
    return code128(code);
}

/** A scale barcode for prepacked weighed goods: PP CCCCC + 5-digit weight (g) or price + check (twin of Catalog ScaleBarcode). */
export function scaleBarcode(scaleCode, value) {
    if (!/^\d{7}$/.test(scaleCode ?? '') || !Number.isFinite(value) || value < 0 || value > 99999) return null;
    const body = `${scaleCode}${String(Math.round(value)).padStart(5, '0')}`;
    return `${body}${gs1Check(body)}`;
}

/** Quiet zone in modules each side. */
export const QUIET = { ean13: 9, ean8: 7, upca: 9, code128: 10 };

import qrcode from 'qrcode-generator';
import { encode, QUIET } from './symbology';

/**
 * Draws a laid-out label (layout.js) on a canvas at `dpmm` dots per millimetre:
 * 8 for 203-dpi label printers, 12 for 300 dpi and for A4 sheets.
 * Barcode bars snap to whole dots so cheap scanners read them.
 */
export const FONT = '"IBM Plex Sans Arabic", "Inter", system-ui, sans-serif';
const ARABIC = /[؀-ۿݐ-ݿﭐ-﷿ﹰ-﻿]/;

export async function fontsReady() {
    try {
        await Promise.all([document.fonts.load(`700 20px ${FONT}`, 'ابت 123'), document.fonts.load(`400 20px ${FONT}`, 'ابت 123')]);
    } catch {
        /* the fallback font prints too */
    }
}

export function paintLabel(elements, { width_mm, height_mm, dpmm = 8, canvas = document.createElement('canvas') } = {}) {
    canvas.width = Math.round(width_mm * dpmm);
    canvas.height = Math.round(height_mm * dpmm);
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.fillStyle = '#000';
    ctx.strokeStyle = '#000';
    const d = (mm) => mm * dpmm;
    for (const e of elements) {
        if (e.type === 'rect') {
            ctx.lineWidth = Math.max(1, Math.round(dpmm * 0.3));
            roundRect(ctx, d(e.x), d(e.y), d(e.w), d(e.h), d(e.radius ?? 0));
            ctx.stroke();
        } else if (e.type === 'line') {
            ctx.fillRect(Math.round(d(e.x)), Math.round(d(e.y)), Math.max(1, Math.round(dpmm * 0.25)), Math.round(d(e.h)));
        } else if (e.type === 'text') {
            paintText(ctx, e, d);
        } else if (e.type === 'barcode') {
            paintBarcode(ctx, e, d, dpmm);
        } else if (e.type === 'qr') {
            paintQr(ctx, e, d);
        }
    }
    return canvas;
}

function roundRect(ctx, x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
}

/** Breaks text into at most `lines` lines that fit `width`, shrinking the font when it must. */
export function fitText(measure, text, width, size, lines, minSize = size * 0.55) {
    const words = String(text).split(/\s+/).filter(Boolean);
    for (let s = size; s >= minSize; s *= 0.92) {
        const out = [];
        let line = '';
        for (const w of words) {
            const next = line ? `${line} ${w}` : w;
            if (measure(next, s) <= width || !line) line = next;
            else out.push(line), (line = w);
        }
        if (line) out.push(line);
        if (out.length <= lines && out.every((l) => measure(l, s) <= width)) return { size: s, lines: out };
    }
    // Still too long: keep the lines that fit and end with an ellipsis.
    const s = minSize;
    const out = [];
    let line = '';
    for (const w of words) {
        const next = line ? `${line} ${w}` : w;
        if (measure(next, s) <= width || !line) line = next;
        else out.push(line), (line = w);
    }
    out.push(line);
    const kept = out.slice(0, lines);
    if (out.length > lines || measure(kept.at(-1), s) > width) {
        let last = kept.at(-1);
        while (last.length > 1 && measure(`${last}…`, s) > width) last = last.slice(0, -1);
        kept[kept.length - 1] = `${last}…`;
    }
    return { size: s, lines: kept };
}

function paintText(ctx, e, d) {
    const weight = e.bold ? 700 : 400;
    const measure = (text, size) => {
        ctx.font = `${weight} ${d(size)}px ${FONT}`;
        return ctx.measureText(text).width / d(1);
    };
    const { size, lines } = fitText(measure, e.text, e.w, e.size, e.lines ?? 1, e.size * (e.minScale ?? 0.55));
    ctx.font = `${weight} ${d(size)}px ${FONT}`;
    ctx.textBaseline = 'middle';
    // Script decides how the text runs; the label's language decides which side "start" is.
    const rtl = ARABIC.test(e.text);
    const startRight = e.rtl ?? rtl;
    ctx.direction = rtl ? 'rtl' : 'ltr';
    const lineH = Math.min(e.h / lines.length, size * 1.25);
    const top = e.y + (e.h - lineH * lines.length) / 2;
    lines.forEach((line, i) => {
        const width = measure(line, size);
        let x = e.x + (e.w - width) / 2;
        if (e.align === 'start') x = startRight ? e.x + e.w - width : e.x;
        if (e.align === 'end') x = startRight ? e.x : e.x + e.w - width;
        // Drawn from the left edge whatever the direction, so the position is exact.
        ctx.textAlign = rtl ? 'right' : 'left';
        const cy = top + lineH * (i + 0.5);
        ctx.fillText(line, d(rtl ? x + width : x), d(cy));
        if (e.strike) ctx.fillRect(d(x), d(cy) - Math.max(1, d(size * 0.05)), d(width), Math.max(1, d(size * 0.08)));
    });
    ctx.direction = 'ltr';
}

function paintBarcode(ctx, e, d, dpmm) {
    const bc = encode(e.code, e.kind === 'qr' ? 'auto' : e.kind);
    if (!bc) return;
    const quiet = QUIET[bc.kind] ?? 10;
    const textH = e.showText ? Math.min(e.h * 0.28, 3.2) : 0;
    const total = bc.modules.length + quiet * 2;
    // Whole dots per module (at least 1, 2 when there is room) so the bars stay sharp.
    const module = Math.max(1, Math.floor(d(e.w) / total));
    const barsW = module * bc.modules.length;
    const x0 = Math.round(d(e.x) + (d(e.w) - barsW) / 2);
    const y0 = Math.round(d(e.y));
    const barH = Math.max(4, Math.round(d(e.h - textH)));
    const guardH = bc.guards.size ? Math.round(barH + d(textH * 0.5)) : barH;
    for (let i = 0; i < bc.modules.length; i++) {
        if (bc.modules[i] === '1') ctx.fillRect(x0 + i * module, y0, module, bc.guards.has(i) ? guardH : barH);
    }
    if (e.showText) {
        const size = Math.min(textH * 0.85, (barsW / dpmm / Math.max(bc.text.length, 8)) * 1.7);
        ctx.font = `400 ${d(size)}px ${FONT}`;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.direction = 'ltr';
        const cy = y0 + barH + d(textH) / 2;
        if (bc.guards.size) {
            // Keep the digits between the guard bars readable.
            ctx.fillStyle = '#fff';
            ctx.fillRect(x0 + 3 * module, y0 + barH, barsW - 6 * module, Math.ceil(d(textH)));
            ctx.fillStyle = '#000';
        }
        ctx.fillText(bc.text, x0 + barsW / 2, cy);
    }
}

function paintQr(ctx, e, d) {
    const qr = qrcode(0, 'M');
    qr.addData(String(e.text));
    qr.make();
    const n = qr.getModuleCount();
    const cell = Math.max(1, Math.floor(d(e.w) / n));
    const size = cell * n;
    const x0 = Math.round(d(e.x) + (d(e.w) - size) / 2);
    const y0 = Math.round(d(e.y) + (d(e.h) - size) / 2);
    for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) if (qr.isDark(r, c)) ctx.fillRect(x0 + c * cell, y0 + r * cell, cell, cell);
}

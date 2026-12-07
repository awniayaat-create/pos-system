import { layoutLabel } from './layout';
import { fontsReady, paintLabel } from './paint';

/**
 * Printing a run of labels three ways:
 *  - sheet: A4 sticker sheets through the browser's print dialog (any office printer)
 *  - roll:  one label per page through the print dialog (label printer with its Windows driver)
 *  - bridge: straight to a label printer through the hardware bridge (TSPL), fastest
 *
 * jobs: [{ item, copies }] (item from formatItem)
 */

/** Each distinct label drawn once; copies only repeat it. */
export async function drawJobs(template, jobs, { dpmm = 12, rtl = true } = {}) {
    await fontsReady();
    return jobs.filter((j) => j.copies > 0).map((j) => ({
        copies: j.copies,
        canvas: paintLabel(layoutLabel(template, j.item, { rtl }), { width_mm: template.width_mm, height_mm: template.height_mm, dpmm }),
    }));
}

/** Where every label of a sheet run goes: page, x, y (mm). `skip` leaves used stickers on the first sheet. */
export function sheetPositions(template, count, skip = 0) {
    const perPage = template.columns * template.rows;
    const out = [];
    for (let n = skip; n < skip + count; n++) {
        const page = Math.floor(n / perPage);
        const k = n % perPage;
        const col = k % template.columns;
        const row = Math.floor(k / template.columns);
        out.push({
            page,
            // Sheets are numbered from the top left whatever the language: that is how the paper is cut.
            x: template.margin_start_mm + col * (template.width_mm + template.spacing_x_mm),
            y: template.margin_top_mm + row * (template.height_mm + template.spacing_y_mm),
        });
    }
    return out;
}

function printHtml(html) {
    const frame = document.createElement('iframe');
    frame.style.cssText = 'position:fixed;inset-inline-end:0;bottom:0;width:0;height:0;border:0';
    document.body.appendChild(frame);
    const doc = frame.contentDocument;
    doc.open();
    doc.write(html);
    doc.close();
    return new Promise((resolve) => {
        const go = () => {
            frame.contentWindow.focus();
            frame.contentWindow.print();
            setTimeout(() => {
                frame.remove();
                resolve(true);
            }, 1000);
        };
        const imgs = [...doc.images];
        Promise.all(imgs.map((i) => (i.complete ? null : new Promise((r) => (i.onload = i.onerror = r))))).then(go);
    });
}

export async function printSheets(template, drawn, { skip = 0 } = {}) {
    const urls = drawn.flatMap((d) => Array(d.copies).fill(d.canvas.toDataURL('image/png')));
    const pos = sheetPositions(template, urls.length, skip);
    const pages = [];
    pos.forEach((p, i) => (pages[p.page] ??= []).push(`<img src="${urls[i]}" style="left:${p.x}mm;top:${p.y}mm">`));
    const w = template.width_mm;
    const h = template.height_mm;
    return printHtml(`<!doctype html><html><head><style>
        @page { size: A4; margin: 0 }
        html, body { margin: 0 }
        .page { position: relative; width: 210mm; height: 297mm; overflow: hidden; page-break-after: always; break-after: page }
        .page:last-child { page-break-after: auto; break-after: auto }
        img { position: absolute; width: ${w}mm; height: ${h}mm }
    </style></head><body>${pages.map((p) => `<div class="page">${(p ?? []).join('')}</div>`).join('')}</body></html>`);
}

export async function printRoll(template, drawn) {
    const w = template.width_mm;
    const h = template.height_mm;
    const imgs = drawn.flatMap((d) => Array(d.copies).fill(`<div class="l"><img src="${d.canvas.toDataURL('image/png')}"></div>`));
    return printHtml(`<!doctype html><html><head><style>
        @page { size: ${w}mm ${h}mm; margin: 0 }
        html, body { margin: 0 }
        .l { width: ${w}mm; height: ${h}mm; overflow: hidden; page-break-after: always; break-after: page }
        .l:last-child { page-break-after: auto; break-after: auto }
        img { width: ${w}mm; height: ${h}mm; display: block }
    </style></head><body>${imgs.join('')}</body></html>`);
}

/** Through the bridge: one request per distinct label, the printer makes the copies. */
export async function printBridge(template, drawn, bridge, printer, onProgress = () => {}) {
    let done = 0;
    for (const d of drawn) {
        await bridge.printLabel(d.canvas, { printer, widthMm: template.width_mm, heightMm: template.height_mm, gapMm: template.gap_mm ?? 2, copies: d.copies });
        done += d.copies;
        onProgress(done);
    }
    return true;
}

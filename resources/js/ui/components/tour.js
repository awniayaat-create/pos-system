/**
 * Where a guided tour's card goes next to its target: below when there is
 * room, else above, else beside; always kept inside the viewport.
 * rect / viewport / card are { left, top, width, height } in pixels.
 */
export function placeCard(rect, viewport, card, gap = 14) {
    const fitsBelow = rect.top + rect.height + gap + card.height <= viewport.height;
    const fitsAbove = rect.top - gap - card.height >= 0;
    let side = fitsBelow ? 'bottom' : fitsAbove ? 'top' : 'center';
    let top;
    let left = rect.left + rect.width / 2 - card.width / 2;
    if (side === 'bottom') top = rect.top + rect.height + gap;
    else if (side === 'top') top = rect.top - gap - card.height;
    else {
        // A big target (the whole 3D view): the card sits inside it, near the bottom.
        top = Math.min(viewport.height - card.height - gap, rect.top + rect.height - card.height - gap);
    }
    left = Math.max(gap, Math.min(viewport.width - card.width - gap, left));
    top = Math.max(gap, Math.min(viewport.height - card.height - gap, top));
    return { side, top, left };
}

/** Has the person finished (or skipped) this tour on this device? */
export function tourSeen(key, storage = globalThis.localStorage) {
    try {
        return !!key && storage?.getItem(`tour.${key}`) === 'done';
    } catch {
        return false;
    }
}

export function markTourSeen(key, storage = globalThis.localStorage) {
    try {
        if (key) storage?.setItem(`tour.${key}`, 'done');
    } catch {
        // private mode
    }
}

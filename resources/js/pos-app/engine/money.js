// Integer money helpers, the twin of App\Core\Money\Money (PHP).
// Amounts are integers in the smallest unit. Never use floats for money.

/** Integer division rounded half away from zero. */
export function divRound(numerator, denominator) {
    if (denominator === 0) throw new Error('Division by zero');
    const negative = (numerator < 0) !== (denominator < 0);
    const n = Math.abs(numerator);
    const d = Math.abs(denominator);
    const q = Math.floor((2 * n + d) / (2 * d));
    return negative ? -q : q;
}

/** "12.5" major units → minor units, rounding half up on the first dropped digit. */
export function fromMajor(amount, decimals) {
    const value = String(amount).trim();
    if (!/^-?\d+(\.\d+)?$/.test(value)) throw new Error(`Not an amount: ${value}`);
    const negative = value.startsWith('-');
    const [whole, fraction = ''] = value.replace('-', '').split('.');
    const padded = fraction.padEnd(decimals + 1, '0');
    let minor = Number(whole) * 10 ** decimals + Number(padded.slice(0, decimals) || 0);
    if (Number(padded[decimals]) >= 5) minor += 1;
    return negative ? -minor : minor;
}

export function toMajor(minor, decimals) {
    if (decimals === 0) return String(minor);
    const sign = minor < 0 ? '-' : '';
    const abs = Math.abs(minor);
    return `${sign}${Math.floor(abs / 10 ** decimals)}.${String(abs % 10 ** decimals).padStart(decimals, '0')}`;
}

/**
 * Foreign minor units → local minor units at a rate of local major units per one foreign
 * major unit ("1310.5"). Twin of Money::convert. BigInt keeps large amounts exact.
 */
export function convert(foreignMinor, foreignDecimals, rate, decimals) {
    const n = BigInt(foreignMinor) * BigInt(fromMajor(rate, 6)) * 10n ** BigInt(decimals);
    const d = 10n ** BigInt(foreignDecimals) * 1000000n;
    const negative = n < 0n;
    const a = negative ? -n : n;
    const q = (2n * a + d) / (2n * d);
    return Number(negative ? -q : q);
}

/** Local minor units → the fewest foreign minor units that cover them (for "pay exactly in dollars"). */
export function convertBack(localMinor, decimals, rate, foreignDecimals) {
    const n = BigInt(localMinor) * 10n ** BigInt(foreignDecimals) * 1000000n;
    const d = BigInt(fromMajor(rate, 6)) * 10n ** BigInt(decimals);
    let q = n / d;
    while (convert(Number(q), foreignDecimals, rate, decimals) < localMinor) q += 1n;
    return Number(q);
}

/** A percentage (e.g. "7.5") of an amount, rounded. */
export function percent(amount, pct) {
    return divRound(amount * fromMajor(pct, 2), 10000);
}

/** Round to a step: nearest (half away from zero), down (towards zero) or up (away from zero). Twin of Money::roundTo. */
export function roundTo(amount, step, mode = 'nearest') {
    if (step <= 1) return amount;
    const sign = amount < 0 ? -1 : 1;
    const abs = Math.abs(amount);
    if (mode === 'down') return sign * Math.floor(abs / step) * step;
    if (mode === 'up') return sign * Math.ceil(abs / step) * step;
    return divRound(amount, step) * step;
}

/** Split an amount over weights so the parts add up exactly (largest remainder). */
export function allocate(amount, weights) {
    const total = weights.reduce((a, b) => a + b, 0);
    if (total === 0) return weights.map(() => 0);
    const parts = [];
    const remainders = [];
    weights.forEach((w, i) => {
        const exact = amount * w;
        parts[i] = Math.trunc(exact / total);
        remainders.push([i, Math.abs(exact % total)]);
    });
    let left = amount - parts.reduce((a, b) => a + b, 0);
    remainders.sort((a, b) => b[1] - a[1] || a[0] - b[0]);
    for (const [i] of remainders) {
        if (left === 0) break;
        parts[i] += left > 0 ? 1 : -1;
        left += left > 0 ? -1 : 1;
    }
    return parts;
}

export function formatMoney(minor, decimals = 0, symbol = '', locale = 'en') {
    const value = (minor ?? 0) / 10 ** decimals;
    const text = new Intl.NumberFormat(locale === 'ar' ? 'en-US' : locale, {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    }).format(value);
    return symbol ? `${text} ${symbol}` : text;
}

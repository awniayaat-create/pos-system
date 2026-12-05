import { shallowRef } from 'vue';
import { convert, convertBack, fromMajor, toMajor } from '@/pos-app/engine/money';

/** The rates the cashier screen started with (kept for offline sales). */
export const rates = shallowRef(null);

/**
 * Paying with dollar banknotes at the cashier. The line starts at the dollars that cover what is
 * left; the keypad then types dollars ("20"), and the line's worth in dinars follows the rate.
 */
export function dollarLine({ method, remaining, isRefund }, currencies, localDecimals) {
    const code = method.currency;
    const rate = currencies?.rates?.[code];
    const spec = currencies?.specs?.[code];
    if (!rate || !spec) return null;

    const label = (foreignMinor) => `${toMajor(foreignMinor, spec.decimals)} ${spec.symbol} × ${Number(rate).toLocaleString('en-US')}`;
    const at = (foreignMinor) => ({
        foreign_amount: foreignMinor,
        amount: convert(foreignMinor, spec.decimals, rate, localDecimals),
        label: label(foreignMinor),
    });
    // A refund pays back exactly; a sale starts at the dollars that cover the rest.
    const start = remaining > 0 ? convertBack(remaining, localDecimals, rate, spec.decimals) : 0;

    return {
        ...at(start),
        rate,
        currency: code,
        decimals: spec.decimals,
        givesChange: !isRefund,
        fromInput: (buffer) => at(buffer ? fromMajor(buffer === '.' ? '0' : buffer, spec.decimals) : 0),
    };
}

/** The order total in dollars (rounded to the cent), for the line under the total. */
export function inDollars(total, currencies, localDecimals, code = 'USD') {
    const rate = currencies?.rates?.[code];
    const spec = currencies?.specs?.[code];
    if (!rate || !spec || !total) return null;
    return `${toMajor(convertBack(Math.abs(total), localDecimals, rate, spec.decimals) * Math.sign(total), spec.decimals)} ${spec.symbol}`;
}

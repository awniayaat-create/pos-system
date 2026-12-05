// Twin of Modules\Messaging\Support\WhatsApp (PHP).

/** An Iraqi number as WhatsApp wants it: 9647701234567. */
export function normalize(phone, country = '964') {
    let digits = String(phone ?? '').replace(/\D+/g, '');
    if (!digits) return null;
    if (digits.startsWith('00')) digits = digits.slice(2);
    if (digits.startsWith(country)) return digits.length >= country.length + 8 ? digits : null;
    if (digits.startsWith('0')) digits = digits.slice(1);
    return digits.length >= 8 ? country + digits : null;
}

export function link(phone, text) {
    const to = normalize(phone);
    return to ? `https://wa.me/${to}?text=${encodeURIComponent(text)}` : null;
}

export function fill(template, values) {
    return Object.entries(values).reduce((s, [k, v]) => s.replaceAll(`{${k}}`, String(v)), template);
}

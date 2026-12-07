// The QR code of a Saudi simplified tax invoice (ZATCA phase 1): base64 of TLV fields
// 1 seller, 2 VAT number, 3 ISO time, 4 total with VAT, 5 VAT. Twin of app/Core/Zatca/ZatcaQr.php.

const amount = (minor, decimals) => (minor / 10 ** decimals).toFixed(2);

export function zatcaQr(seller, vatNumber, at, total, vat, decimals = 2) {
    const time = typeof at === 'string' ? at : new Date(at).toISOString().replace(/\.\d{3}Z$/, 'Z');
    const encoder = new TextEncoder();
    const bytes = [];
    [seller ?? '', vatNumber ?? '', time, amount(total, decimals), amount(vat, decimals)].forEach((value, i) => {
        let data = encoder.encode(String(value));
        if (data.length > 255) data = data.slice(0, 255);
        bytes.push(i + 1, data.length, ...data);
    });
    let binary = '';
    for (const b of bytes) binary += String.fromCharCode(b);
    return btoa(binary);
}

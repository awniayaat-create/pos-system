import qrcode from 'qrcode-generator';

/** An SVG QR code for short text (order numbers). Generated locally, no network. */
export function qrSvg(text) {
    const qr = qrcode(0, 'M');
    qr.addData(String(text));
    qr.make();
    return qr.createSvgTag({ cellSize: 3, margin: 0, scalable: true });
}

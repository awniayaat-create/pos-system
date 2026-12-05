import { createApp, h } from 'vue';
import Receipt from './Receipt.vue';

/**
 * Prints a receipt. Phase 1 prints through the browser (the print dialog, or
 * silently with Chrome's --kiosk-printing). The hardware bridge (phase 2)
 * takes over when it answers on the local machine.
 */
export async function printReceipt(receipt, labels = {}) {
    if (await window.posBridge?.printReceipt?.(receipt, labels)) return 'bridge';

    let host = document.getElementById('receipt-print');
    if (!host) {
        host = document.createElement('div');
        host.id = 'receipt-print';
        document.body.appendChild(host);
    }
    const app = createApp({ render: () => h(Receipt, { receipt, labels }) });
    app.mount(host);
    await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    document.body.classList.add('printing-receipt');
    window.print();
    document.body.classList.remove('printing-receipt');
    app.unmount();
    return 'browser';
}

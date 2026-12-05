import { defineStore } from 'pinia';
import axios from 'axios';

/** Does paying with this method need the wallet prompt (a QR to show, a transfer number to type, a gateway)? */
export function needsPrompt(method, online) {
    return !!(method.merchant_qr || method.require_reference || (method.wallet === 'zaincash' && online));
}

/**
 * Wallet payments on the cashier screen. The shop's QR and the typed transfer number work
 * offline; with ZainCash set up on the server the till asks the gateway and waits for the payment.
 */
export const useWallets = defineStore('wallets', {
    state: () => ({ pos: null, online: false, prompt: null }),
    actions: {
        init(pos, config) {
            this.pos = pos;
            this.online = !!config?.zaincash;
        },

        /** Resolves the payment line's extra fields ({ reference }) or null when cancelled. */
        transfer({ method, remaining, isRefund }) {
            if (!needsPrompt(method, this.online)) return {};
            return new Promise((resolve) => (this.prompt = { method, remaining, isRefund, resolve, gateway: method.wallet === 'zaincash' && this.online && !isRefund }));
        },

        async request(amount) {
            const { data } = await axios.post(route('pos.wallets.zaincash.start'), { amount, order_uid: this.pos.current.uid });
            return data;
        },

        async status(id) {
            const { data } = await axios.get(route('pos.wallets.status', id));
            return data;
        },

        close(result = null) {
            this.prompt?.resolve(result);
            this.prompt = null;
        },
    },
});

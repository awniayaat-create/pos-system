import { defineStore } from 'pinia';
import axios from 'axios';

/** Gateway names shown on the till. */
export const GATEWAY_NAMES = { zaincash: 'ZainCash', qicard: 'Qi Card' };

/** Does paying with this method need the wallet prompt (a QR to show, a transfer number to type, a gateway)? */
export function needsPrompt(method, gateways) {
    return !!(method.merchant_qr || method.require_reference || gateways?.[method.wallet]);
}

/**
 * Wallet payments on the cashier screen. The shop's QR and the typed transfer number work
 * offline; with ZainCash or Qi Card set up on the server the till asks the gateway and waits for the payment.
 */
export const useWallets = defineStore('wallets', {
    state: () => ({ pos: null, gateways: {}, prompt: null }),
    actions: {
        init(pos, config) {
            this.pos = pos;
            this.gateways = { ...(config ?? {}) };
        },

        /** Resolves the payment line's extra fields ({ reference }) or null when cancelled. */
        transfer({ method, remaining, isRefund }) {
            if (!needsPrompt(method, this.gateways)) return {};
            const gateway = this.gateways[method.wallet] && !isRefund ? method.wallet : null;
            return new Promise((resolve) => (this.prompt = { method, remaining, isRefund, resolve, gateway }));
        },

        async request(provider, amount) {
            const { data } = await axios.post(route('pos.wallets.start', provider), { amount, order_uid: this.pos.current.uid });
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

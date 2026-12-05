import { defineStore } from 'pinia';
import axios from 'axios';

const toast = (type, message) => window.dispatchEvent(new CustomEvent('toast', { detail: { type, message } }));

/** Points a customer can use for an amount: whole points, at least the minimum. */
export function pointsCover(points, rules, remaining) {
    if (!rules?.enabled || points < (rules.min_redeem ?? 0) || points <= 0) return 0;
    return Math.min(remaining, points * rules.point_value);
}

/** Points a payment of this amount uses (rounded up, like the server). */
export function pointsFor(amount, rules) {
    return Math.ceil(Math.abs(amount) / rules.point_value) * Math.sign(amount);
}

/** Points a sale earns on what was paid with money. */
export function pointsEarned(amount, rules) {
    const p = Math.floor(Math.abs(amount) / rules.earn_per);
    return amount < 0 ? -p : p;
}

/**
 * The loyalty part of the cashier screen: customers' points (kept on the device
 * for offline use) and paying with points or a gift card.
 */
export const useLoyalty = defineStore('loyalty', {
    state: () => ({ pos: null, rules: null, points: {}, prompt: null, labels: {} }),
    actions: {
        init(pos, loyalty, labels) {
            this.pos = pos;
            this.rules = loyalty;
            this.points = { ...(loyalty.points ?? {}) };
            this.labels = labels;
            pos.afterPay.push((order, payments, priced) => this.afterPay(order, payments, priced));
        },

        pointsOf(customerId) {
            return this.points[customerId] ?? 0;
        },

        /** Asks for a gift card's code, checks its balance online; resolves the payment line or null. */
        voucher({ remaining, isRefund }) {
            return new Promise((resolve) => (this.prompt = { kind: 'voucher', remaining, isRefund, resolve }));
        },

        async lookup(code) {
            const { data } = await axios.get(route('pos.loyalty.card', encodeURIComponent(code.trim())));
            return data.card;
        },

        points_({ pos, remaining, isRefund }) {
            const customer = pos.current.customer;
            if (!customer) return null;
            const have = this.pointsOf(customer.id);
            if (!isRefund) {
                const cover = pointsCover(have, this.rules, remaining);
                if (!cover) {
                    toast('warning', (this.labels.notEnough ?? 'Not enough points').replace(':n', this.rules.min_redeem));
                    return null;
                }
            }
            return new Promise((resolve) => (this.prompt = { kind: 'points', remaining, isRefund, have, resolve }));
        },

        close(result = null) {
            this.prompt?.resolve(result);
            this.prompt = null;
        },

        /** The points change on this device at once; the server's count wins at the next refresh. */
        afterPay(order, payments, priced) {
            if (!order.customer_id || !this.rules?.enabled) return;
            const type = (p) => this.pos.paymentMethods.find((m) => m.id === p.method_id)?.type;
            let stored = 0;
            let spent = 0;
            for (const p of payments) {
                const sign = order.refund_of ? -1 : 1;
                const amount = sign * p.amount;
                if (type(p) === 'points') spent += pointsFor(amount, this.rules);
                if (type(p) === 'points' || type(p) === 'voucher') stored += amount;
            }
            const earned = pointsEarned(priced.total - stored, this.rules);
            this.points[order.customer_id] = this.pointsOf(order.customer_id) - spent + earned;
        },

        async refresh(customerId) {
            try {
                const { data } = await axios.get(route('pos.loyalty.points', customerId));
                this.points[customerId] = data.points;
            } catch {
                // offline: keep what the device knows
            }
        },
    },
});

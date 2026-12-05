import { defineStore } from 'pinia';
import axios from 'axios';

const toast = (type, message) => window.dispatchEvent(new CustomEvent('toast', { detail: { type, message } }));

/** Which tab of the board an order sits in. */
export function stageOf(order) {
    if (order.state === 'delivered') return 'collect';
    return order.state === 'accepted' ? 'kitchen' : order.state;
}

/** Minutes since a time, for "waiting 12 min". */
export const minutesSince = (iso, now = Date.now()) => Math.max(0, Math.floor((now - new Date(iso).getTime()) / 60000));

/**
 * Delivery and phone orders on the cashier screen: a board polled from the
 * server, the kitchen ticket printed on accept, and payment through the usual
 * order tab (its uid is the channel order's uuid, so the server links them).
 */
export const useChannels = defineStore('channels', {
    state: () => ({
        pos: null,
        list: [],
        orders: [],
        seen: new Set(),
        open: false,
        tab: 'new',
        busy: null,
        pollSeconds: 20,
        labels: {},
        couriers: [],          // set by the Delivery module: the shop's drivers
        assignCourier: null,   // (order, courier) => Promise, set by the Delivery module
    }),

    getters: {
        /** Cash a driver brought back, by driver: orders delivered and not paid on the app. */
        toCollect: (s) => {
            const map = {};
            for (const o of s.orders) {
                if (o.state !== 'delivered' || o.paid || o.prepaid) continue;
                const key = o.courier ?? '—';
                (map[key] ??= { courier: key, orders: [], total: 0 }).orders.push(o);
                map[key].total += o.total;
            }
            return Object.values(map);
        },
        byStage: (s) => {
            const map = { new: [], kitchen: [], ready: [], out: [], collect: [] };
            for (const o of s.orders) map[stageOf(o)]?.push(o);
            return map;
        },
        waiting: (s) => s.orders.filter((o) => o.state === 'new').length,
        apps: (s) => s.list.filter((c) => c.kind !== 'phone'),
        paused: (s) => s.list.filter((c) => c.paused_until && new Date(c.paused_until) > new Date()),
    },

    actions: {
        init(pos, data, labels = {}) {
            this.pos = pos;
            this.list = data.list ?? [];
            this.pollSeconds = data.poll_seconds ?? 20;
            this.labels = labels;
        },

        async poll() {
            try {
                const { data } = await axios.get(route('pos.channels.orders'));
                const fresh = data.orders.filter((o) => o.state === 'new' && !this.seen.has(o.uuid));
                if (fresh.length && this.seen.size) {
                    chime();
                    toast('info', `${this.labels.newOrder ?? 'New delivery order'}: ${fresh.map((o) => o.number).join(', ')}`);
                }
                for (const o of data.orders) this.seen.add(o.uuid);
                this.seen.add('*'); // the first load is not "new"
                this.orders = data.orders;
                if (data.channels) this.list = data.channels;
            } catch (e) {
                if (!e.response) this.pos.online = false;
            }
        },

        replace(order) {
            const i = this.orders.findIndex((o) => o.uuid === order.uuid);
            const closed = order.state === 'cancelled' || (order.state === 'delivered' && order.paid);
            if (i === -1 && !closed) this.orders.push(order);
            else if (i !== -1 && closed) this.orders.splice(i, 1);
            else if (i !== -1) this.orders[i] = order;
        },

        async act(order, action, body = {}) {
            this.busy = order.uuid;
            try {
                const { data } = await axios.post(route('pos.channels.move', { channelOrder: order.uuid, action }), body);
                this.replace(data.order);
                if (data.kitchen?.length) await this.pos.printKitchen?.(data.kitchen);
                return data.order;
            } catch (e) {
                if (e.response?.data?.order) this.replace(e.response.data.order);
                toast('error', e.response?.data?.message ?? this.labels.offline ?? 'No connection');
                return null;
            } finally {
                this.busy = null;
            }
        },

        /** "Busy": the app takes no orders for a while (0 = open again). */
        async pause(channel, minutes) {
            try {
                const { data } = await axios.post(route('pos.channels.pause', channel.id), { minutes });
                this.list = this.list.map((c) => (c.id === channel.id ? data.channel : c));
            } catch (e) {
                toast('error', e.response?.data?.message ?? this.labels.offline ?? 'No connection');
            }
        },

        async handOver(order, courier) {
            if (courier?.id && this.assignCourier) {
                this.busy = order.uuid;
                try {
                    const updated = await this.assignCourier(order, courier);
                    if (updated) this.replace(updated);
                    return updated;
                } catch (e) {
                    toast('error', e.response?.data?.message ?? this.labels.offline ?? 'No connection');
                    return null;
                } finally {
                    this.busy = null;
                }
            }
            return this.act(order, 'out', { courier: courier?.name ?? order.channel_name });
        },

        /** Puts the order in a tab of the cashier screen, to take the money. */
        take(order) {
            const pos = this.pos;
            let tab = pos.orders.find((o) => o.uid === order.uuid);
            if (!tab) {
                tab = pos.newOrder();
                tab.uid = order.uuid;
            }
            pos.currentUid = tab.uid;
            tab.lines = order.lines.map((l) => {
                const product = pos.productsById.get(l.product_id);
                return {
                    key: l.key, product_id: l.product_id, name: l.name, quantity: String(l.quantity), unit_price: l.unit_price,
                    options: [], discount_percent: '0', note: l.note ?? '', uom: product?.uom ?? 'unit', taxes: product?.taxes ?? [], price_overridden: false,
                };
            });
            tab.channel = order.channel;
            tab.channel_order = { uuid: order.uuid, number: order.number, name: order.channel_name, color: order.channel_color, prepaid: order.prepaid, address: order.address, customer_name: order.customer_name, customer_phone: order.customer_phone };
            const customer = order.customer_id ? pos.customers.find((c) => c.id === order.customer_id) : null;
            if (customer) {
                tab.customer_id = customer.id;
                tab.customer = customer;
            }
            tab.note = [order.number, order.customer_name, order.customer_phone].filter(Boolean).join(' · ');
            pos.selectedKey = tab.lines.at(-1)?.key ?? null;
            pos.applyPromotions(tab);
            this.open = false;
            return tab;
        },

        /** A driver handed over the cash of their delivered orders: each is paid in cash at once. */
        async collectFrom(group) {
            const cash = this.pos.paymentMethods.find((m) => m.type === 'cash');
            if (!cash) return;
            for (const order of group.orders) {
                this.take(order);
                await this.pos.pay([{ method_id: cash.id, amount: this.pos.priced.total }]);
                this.replace({ ...order, paid: true });
            }
            window.posBridge?.openDrawer?.();
            toast('success', `${group.courier}: ${this.labels.settled ?? 'Settled'}`);
            this.open = true;
        },

        /** Paid on the app: recorded at once with the channel's payment method. */
        async settle(order) {
            if (!order.prepaid || !order.payment_method_id) return this.take(order);
            this.take(order);
            const total = this.pos.priced.total;
            await this.pos.pay([{ method_id: order.payment_method_id, amount: total }]);
            this.replace({ ...order, paid: true });
            toast('success', `${order.number}: ${this.labels.settled ?? 'Settled'}`);
            this.open = true;
            return null;
        },
    },
});

let audio;
function chime() {
    try {
        audio ??= new AudioContext();
        [880, 1320].forEach((f, i) => {
            const o = audio.createOscillator();
            const g = audio.createGain();
            o.frequency.value = f;
            g.gain.value = 0.06;
            o.connect(g).connect(audio.destination);
            o.start(audio.currentTime + i * 0.18);
            o.stop(audio.currentTime + i * 0.18 + 0.15);
        });
    } catch {
        // no audio
    }
}

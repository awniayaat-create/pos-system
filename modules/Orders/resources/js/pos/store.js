import { defineStore } from 'pinia';
import axios from 'axios';
import { priceOrder } from '@modules/Pricing/resources/js/pricing';
import { buildBarcodeIndex, lookupBarcode } from '@modules/Catalog/resources/js/barcode';
import { fromMajor } from '@/pos-app/engine/money';
import { outbox } from './outbox';
import { uuid } from './uuid';

const emptyOrder = () => ({ uid: uuid(), lines: [], discount_percent: '0', note: '', refund_of: null, approvals: {}, customer_id: null, created_at: Date.now() });
const storageKey = (configId) => `pos.orders.${configId}`;

/**
 * The cashier screen's state: the open orders (tabs), the catalog, the
 * cashier, and the outbox of paid orders. Open orders survive a page reload.
 */
export const usePos = defineStore('pos', {
    state: () => ({
        config: null,
        session: null,
        settings: {},
        products: [],
        categories: [],
        paymentMethods: [],
        barcodeIndex: new Map(),
        scale: null,
        cashier: null,        // who is selling now ({id, name})
        cashierToken: null,   // proof of a PIN switch
        orders: [],
        currentUid: null,
        selectedKey: null,    // selected line
        online: navigator.onLine,
        pendingCount: 0,
        rejectedCount: 0,
        syncing: false,
    }),

    getters: {
        current: (s) => s.orders.find((o) => o.uid === s.currentUid) ?? null,
        productsById: (s) => new Map(s.products.map((p) => [p.id, p])),
        priced() {
            const o = this.current;
            if (!o) return null;
            return priceOrder(o.lines, o.discount_percent, this.settings.cash_rounding ?? 0);
        },
        selectedLine() {
            return this.current?.lines.find((l) => l.key === this.selectedKey) ?? null;
        },
    },

    actions: {
        boot(props) {
            this.config = props.config;
            this.session = props.session;
            this.settings = props.settings;
            this.products = props.catalog.products;
            this.categories = props.catalog.categories;
            this.scale = props.catalog.scale;
            this.paymentMethods = props.paymentMethods;
            this.barcodeIndex = buildBarcodeIndex(this.products);
            this.cashier = props.cashier;

            const saved = JSON.parse(localStorage.getItem(storageKey(this.config.id)) ?? 'null');
            this.orders = saved?.orders?.length ? saved.orders : [emptyOrder()];
            this.currentUid = this.orders.find((o) => o.uid === saved?.currentUid)?.uid ?? this.orders[0].uid;
            this.refreshCounts();

            window.addEventListener('online', () => { this.online = true; this.sync(); });
            window.addEventListener('offline', () => (this.online = false));
            this.$subscribe(() => this.persist(), { detached: true });
        },

        persist() {
            if (!this.config) return;
            localStorage.setItem(storageKey(this.config.id), JSON.stringify({ orders: this.orders, currentUid: this.currentUid }));
        },

        // ---- orders (tabs) ----
        newOrder() {
            const order = emptyOrder();
            this.orders.push(order);
            this.currentUid = order.uid;
            this.selectedKey = null;
            return order;
        },
        selectOrder(uid) {
            this.currentUid = uid;
            this.selectedKey = this.current?.lines.at(-1)?.key ?? null;
        },
        discardOrder(uid = this.currentUid) {
            this.orders = this.orders.filter((o) => o.uid !== uid);
            if (!this.orders.length) this.orders.push(emptyOrder());
            if (!this.orders.some((o) => o.uid === this.currentUid)) this.currentUid = this.orders.at(-1).uid;
            this.selectedKey = null;
        },

        // ---- lines ----
        addProduct(product, quantity = '1') {
            const order = this.current;
            if (order.refund_of) return false; // a refund only takes lines from the original order
            const same = !product.weighable && order.lines.find((l) => l.product_id === product.id && !l.price_overridden && l.discount_percent === '0' && !l.note);
            if (same) {
                same.quantity = String(Math.round((parseFloat(same.quantity) + parseFloat(quantity)) * 1000) / 1000);
                this.selectedKey = same.key;
                return same;
            }
            const line = {
                key: uuid(),
                product_id: product.id,
                name: product.name,
                uom: product.uom,
                unit_price: product.price,
                quantity: String(parseFloat(quantity)),
                discount_percent: '0',
                taxes: product.taxes,
                price_overridden: false,
                note: '',
            };
            order.lines.push(line);
            this.selectedKey = line.key;
            return line;
        },

        scan(code) {
            const hit = lookupBarcode(code.trim(), this.barcodeIndex, this.scale);
            if (!hit) return null;
            return this.addProduct(hit.product, hit.quantity);
        },

        setQuantity(line, qty) {
            if (this.current.refund_of) {
                // A refund line can only go down to minus what is left to refund.
                const max = parseFloat(line.refundable);
                qty = String(-Math.min(Math.abs(parseFloat(qty) || 0), max));
            }
            line.quantity = qty === '' || qty === '-' ? '0' : qty;
        },
        setDiscount(line, pct) {
            line.discount_percent = String(Math.min(100, parseFloat(pct) || 0));
        },
        setPrice(line, major) {
            line.unit_price = fromMajor(major || '0', this.settings.currency?.decimals ?? 0);
            line.price_overridden = line.unit_price !== this.productsById.get(line.product_id)?.price;
        },
        removeLine(line) {
            const order = this.current;
            const i = order.lines.indexOf(line);
            order.lines.splice(i, 1);
            this.selectedKey = order.lines[Math.min(i, order.lines.length - 1)]?.key ?? null;
        },

        /** Start a refund of a recorded order (from the orders screen). */
        startRefund(original) {
            const order = this.newOrder();
            order.refund_of = { id: original.id, number: original.number };
            order.discount_percent = '0';
            for (const l of original.lines) {
                if (parseFloat(l.refundable) <= 0) continue;
                const product = this.productsById.get(l.product_id);
                order.lines.push({
                    key: uuid(),
                    product_id: l.product_id,
                    name: l.name,
                    uom: l.uom,
                    unit_price: l.unit_price,
                    quantity: String(-parseFloat(l.refundable)),
                    refundable: l.refundable,
                    discount_percent: l.discount_percent,
                    taxes: product?.taxes ?? [],
                    price_overridden: false,
                    refunded_line_id: l.id,
                    note: '',
                });
            }
            this.selectedKey = order.lines[0]?.key ?? null;
        },

        // ---- paying ----
        nextNumber() {
            const key = `pos.seq.${this.session.id}`;
            const n = Number(localStorage.getItem(key) ?? 0) + 1;
            localStorage.setItem(key, String(n));
            return `${this.session.name}-${String(n).padStart(4, '0')}`;
        },

        /** Records the current order with its payments; returns what the receipt needs. */
        async pay(payments) {
            const order = this.current;
            const priced = this.priced;
            const lines = order.lines.filter((l) => parseFloat(l.quantity) !== 0);
            const payload = {
                client_uuid: order.uid,
                session_id: this.session.id,
                local_number: this.nextNumber(),
                ordered_at: new Date().toISOString(),
                cashier_token: this.cashierToken,
                customer_id: order.customer_id,
                refunded_order_id: order.refund_of?.id ?? null,
                order_discount_percent: order.discount_percent,
                note: order.note || null,
                total: priced.total,
                approvals: order.approvals,
                lines: lines.map((l) => ({
                    product_id: l.product_id,
                    quantity: l.quantity,
                    unit_price: l.unit_price,
                    discount_percent: l.discount_percent,
                    note: l.note || null,
                    refunded_line_id: l.refunded_line_id ?? null,
                })),
                payments: payments.map((p) => ({ method_id: p.method_id, amount: p.amount, reference: p.reference ?? null })),
            };
            outbox.add(payload);

            const tendered = payments.reduce((s, p) => s + p.amount, 0);
            const change = order.refund_of ? 0 : Math.max(0, tendered - priced.total);
            const pricedAll = priceOrder(lines, order.discount_percent, this.settings.cash_rounding ?? 0);
            const done = {
                number: payload.local_number,
                is_refund: !!order.refund_of,
                refund_of: order.refund_of?.number,
                ordered_at: payload.ordered_at,
                cashier: this.cashier.name,
                lines: lines.map((l, i) => ({ ...l, ...pricedAll.lines[i], taxes: pricedAll.lines[i].taxes.map((t) => ({ ...t, name: l.taxes.find((x) => x.id === t.id)?.name })) })),
                subtotal: pricedAll.subtotal,
                tax: pricedAll.tax,
                discount: pricedAll.discount,
                rounding: pricedAll.rounding,
                total: pricedAll.total,
                payments: payments.map((p) => ({ name: this.paymentMethods.find((m) => m.id === p.method_id)?.name, amount: p.amount, tendered: p.amount })),
                change,
            };

            this.discardOrder(order.uid);
            this.refreshCounts();
            this.sync();
            return done;
        },

        async sync() {
            if (this.syncing || !outbox.pending().length) return;
            this.syncing = true;
            try {
                const results = await outbox.flush(route('pos.orders.sync'), 50);
                this.online = true;
                return results;
            } catch {
                this.online = false;
            } finally {
                this.syncing = false;
                this.refreshCounts();
            }
        },

        refreshCounts() {
            this.pendingCount = outbox.pending().length;
            this.rejectedCount = outbox.rejected().length;
        },

        // ---- session ----
        async openSession(openingCash) {
            const { data } = await axios.post(route('pos.sessions.open', this.config.id), { opening_cash: openingCash });
            this.session = data.session;
        },
        async closeSession(countedCash, reason) {
            await this.sync();
            if (outbox.pending().length) throw new Error('pending');
            const { data } = await axios.post(route('pos.sessions.close', this.session.id), { counted_cash: countedCash, reason });
            this.session = null;
            this.orders = [emptyOrder()];
            this.currentUid = this.orders[0].uid;
            return data.report;
        },
    },
});

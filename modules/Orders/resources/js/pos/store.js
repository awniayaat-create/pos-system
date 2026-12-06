import { defineStore } from 'pinia';
import axios from 'axios';
import { priceOrder } from '@modules/Pricing/resources/js/pricing';
import { buildBarcodeIndex, lookupBarcode } from '@modules/Catalog/resources/js/barcode';
import { divRound, fromMajor } from '@/pos-app/engine/money';
import { outbox } from './outbox';
import { kv } from './db';
import { mergeCatalog, isEmptyChange } from './catalog-sync';
import { uuid } from './uuid';
import { bestFor, localTime } from '@modules/Promotions/resources/js/promotions';

export const APP_VERSION = '2.0.0';
let timers = null;

const emptyOrder = () => ({ uid: uuid(), lines: [], discount_percent: '0', note: '', refund_of: null, approvals: {}, customer_id: null, customer: null, created_at: Date.now() });
const storageKey = (configId) => `pos.orders.${configId}`;
const snapshotKey = (configId) => `snapshot.${configId}`;

/** This browser's id, kept for good: the server counts the orders each device still holds. */
export function deviceId() {
    let id = localStorage.getItem('pos.device');
    if (!id) {
        id = uuid();
        localStorage.setItem('pos.device', id);
    }
    return id;
}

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
        taxes: [],
        catalogVersion: 0,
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
        fromSnapshot: false,  // the page came from the device's cache (offline start)
        promotions: [],       // running promotions (Promotions module), applied on the device
        customers: [],        // kept on the device for offline search (Customers module)
        customersEnabled: false,
        optionPicker: null,   // set by a module (Restaurant): product => Promise<options[] | null>
        printKitchen: null,   // set by a module (Restaurant): kitchen tickets => prints them at the stations
        beforePay: [],        // modules' async (order) => void, run before an order is recorded (send to kitchen…)
        afterPay: [],         // modules' (order, payments, priced) => void, once it is saved on the device (points…)
    }),

    getters: {
        current: (s) => s.orders.find((o) => o.uid === s.currentUid) ?? null,
        productsById: (s) => new Map(s.products.map((p) => [p.id, p])),
        priced() {
            const o = this.current;
            if (!o) return null;
            return priceOrder(o.lines, o.discount_percent, this.settings.cash_rounding ?? 0, this.settings.rounding_mode ?? 'nearest');
        },
        selectedLine() {
            return this.current?.lines.find((l) => l.key === this.selectedKey) ?? null;
        },
    },

    actions: {
        /**
         * Starts the screen from the page props. When the device holds a newer
         * snapshot (the page itself came from the offline cache), that wins.
         */
        async boot(props) {
            this.config = props.config;
            this.cashier = props.cashier;
            this.applyServerState(props);

            const saved = JSON.parse(localStorage.getItem(storageKey(this.config.id)) ?? 'null');
            this.orders = saved?.orders?.length ? saved.orders : [emptyOrder()];
            this.currentUid = this.orders.find((o) => o.uid === saved?.currentUid)?.uid ?? this.orders[0].uid;
            this.$subscribe(() => this.persist(), { detached: true });

            window.addEventListener('online', () => { this.online = true; this.sync(); this.heartbeat(); });
            window.addEventListener('offline', () => (this.online = false));

            try {
                const snapshot = await kv.get(snapshotKey(this.config.id));
                if (snapshot && snapshot.saved_at > (props.served_at ?? 0)) {
                    this.applyServerState(snapshot);
                    this.fromSnapshot = true;
                } else {
                    await this.saveSnapshot();
                }
            } catch {
                // IndexedDB unavailable (private mode): the screen still works online.
            }
            await this.refreshCounts();
            this.customersEnabled = typeof route === 'function' && route().has('pos.customers.index');
            if (this.customersEnabled) this.loadCustomers();
            this.startTimers();
        },

        // ---- customers ----
        async loadCustomers() {
            this.customers = (await kv.get('customers', [])) ?? [];
            try {
                const { data } = await axios.get(route('pos.customers.index'));
                this.customers = data.customers;
                await kv.set('customers', this.customers);
            } catch {
                // offline: the copy on the device will do
            }
        },
        searchCustomers(q) {
            const term = q.trim().toLowerCase();
            const list = term ? this.customers.filter((c) => c.name.toLowerCase().includes(term) || (c.phone ?? '').includes(term)) : this.customers;
            return list.slice(0, 50);
        },
        setCustomer(customer) {
            if (!this.current) return;
            this.current.customer = customer ? { ...customer } : null;
            this.current.customer_id = customer?.id ?? null;
        },
        async createCustomer(name, phone) {
            const { data } = await axios.post(route('pos.customers.store'), { name, phone: phone || null });
            this.customers = [data.customer, ...this.customers];
            await kv.set('customers', this.customers);
            return data.customer;
        },
        /** A customer pays what they owe; cash goes into this session's drawer. */
        async receivePayment(customer, amount, methodId) {
            const { data } = await axios.post(route('pos.customers.payments', customer.id), { amount, method_id: methodId, session_id: this.session.id, client_uuid: uuid() });
            this.customers = this.customers.map((c) => (c.id === customer.id ? data.customer : c));
            for (const o of this.orders) if (o.customer?.id === customer.id) o.customer = { ...data.customer };
            await kv.set('customers', this.customers);
            return data.customer;
        },

        applyServerState(state) {
            this.session = state.session;
            this.settings = { ...this.settings, ...state.settings };
            this.paymentMethods = state.paymentMethods;
            this.promotions = state.promotions ?? [];
            this.setCatalog(state.catalog);
        },

        setCatalog(catalog) {
            this.products = catalog.products;
            this.categories = catalog.categories;
            this.taxes = catalog.taxes ?? [];
            this.scale = catalog.scale;
            this.catalogVersion = catalog.version ?? 0;
            this.barcodeIndex = buildBarcodeIndex(this.products);
        },

        catalogState() {
            return { products: this.products, categories: this.categories, taxes: this.taxes, scale: this.scale, version: this.catalogVersion };
        },

        /** What the screen needs to start again without the server. */
        async saveSnapshot() {
            if (!this.config) return;
            const { currency, ...settings } = this.settings;
            await kv.set(snapshotKey(this.config.id), {
                saved_at: Date.now(),
                session: this.session,
                settings: { ...settings, currency },
                paymentMethods: this.paymentMethods,
                promotions: this.promotions,
                catalog: this.catalogState(),
            });
        },

        startTimers() {
            if (timers) return;
            const every = (seconds, fn) => setInterval(fn, Math.max(15, seconds) * 1000);
            timers = [
                every(this.settings.heartbeat_seconds ?? 60, () => this.heartbeat()),
                every(this.settings.catalog_refresh_seconds ?? 60, () => this.refreshCatalog()),
                every(30, () => this.sync()),
            ];
            this.heartbeat();
            if (this.fromSnapshot || navigator.onLine) this.refreshCatalog();
            this.sync();
        },

        /** Pulls product changes from the server; quiet when offline. */
        async refreshCatalog() {
            try {
                const { data } = await axios.get(route('pos.catalog'), { params: { since: this.catalogVersion } });
                this.online = true;
                if (isEmptyChange(data)) return false;
                this.setCatalog(mergeCatalog(this.catalogState(), data));
                await this.saveSnapshot();
                return true;
            } catch (e) {
                if (!e.response) this.online = false;
                return false;
            }
        },

        /** Tells the server this device is alive and how many orders it still holds. */
        async heartbeat() {
            await this.refreshCounts();
            try {
                const { data } = await axios.post(route('pos.heartbeat'), {
                    device_id: deviceId(),
                    name: localStorage.getItem('pos.device.name') || null,
                    config_id: this.config.id,
                    session_id: this.session?.id ?? null,
                    pending: this.pendingCount,
                    rejected: this.rejectedCount,
                    app_version: APP_VERSION,
                });
                this.online = true;
                if (this.session && data.session_state === 'closed') {
                    // Closed from another screen or by a manager.
                    this.session = null;
                    await this.saveSnapshot();
                }
            } catch (e) {
                if (!e.response) this.online = false;
            }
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
        addProduct(product, quantity = '1', options = []) {
            const order = this.current;
            if (order.refund_of) return false; // a refund only takes lines from the original order
            options = options ?? [];
            const optionKey = (list) => (list ?? []).map((o) => o.id).sort((a, b) => a - b).join(',');
            const same = !product.weighable && order.lines.find((l) => l.product_id === product.id && !l.price_overridden && !l.manual_discount && !l.note && optionKey(l.options) === optionKey(options));
            if (same) {
                same.quantity = String(Math.round((parseFloat(same.quantity) + parseFloat(quantity)) * 1000) / 1000);
                this.selectedKey = same.key;
                this.applyPromotions();
                return same;
            }
            const line = {
                key: uuid(),
                product_id: product.id,
                name: product.name,
                uom: product.uom,
                // Options (size, extras) add to the price; the server checks the same sum.
                unit_price: product.price + options.reduce((sum, o) => sum + o.price, 0),
                options: options.map((o) => ({ id: o.id, name: o.name, price: o.price })),
                quantity: String(parseFloat(quantity)),
                discount_percent: '0',
                taxes: product.taxes,
                price_overridden: false,
                note: '',
            };
            order.lines.push(line);
            this.selectedKey = line.key;
            this.applyPromotions();
            return line;
        },

        scan(code) {
            const hit = lookupBarcode(code.trim(), this.barcodeIndex, this.scale);
            if (!hit) return null;
            if (hit.product.available === false) return 'sold_out';
            return this.addProduct(hit.product, hit.quantity);
        },

        /** Sold out ("86") or back in: needs the server, since every channel must hear of it. */
        async setAvailability(product, available) {
            try {
                const { data } = await axios.post(route('products.availability', product.id), { available }, { headers: { Accept: 'application/json' } });
                const local = this.products.find((p) => p.id === product.id);
                if (local) local.available = data.product.available;
                await this.saveSnapshot();
                return true;
            } catch {
                return false;
            }
        },

        setQuantity(line, qty) {
            if (this.current.refund_of) {
                // A refund line can only go down to minus what is left to refund.
                const max = parseFloat(line.refundable);
                qty = String(-Math.min(Math.abs(parseFloat(qty) || 0), max));
            }
            line.quantity = qty === '' || qty === '-' ? '0' : qty;
            this.applyPromotions();
        },
        setDiscount(line, pct) {
            // A discount typed by the cashier replaces any promotion on the line.
            line.manual_discount = true;
            line.promotion_id = null;
            line.promotion_name = null;
            line.discount_amount = 0;
            line.discount_percent = String(Math.min(100, parseFloat(pct) || 0));
        },
        setPrice(line, major) {
            line.unit_price = fromMajor(major || '0', this.settings.currency?.decimals ?? 0);
            const extra = (line.options ?? []).reduce((sum, o) => sum + o.price, 0);
            line.price_overridden = line.unit_price !== (this.productsById.get(line.product_id)?.price ?? 0) + extra;
            this.applyPromotions();
        },

        /** Puts the best running promotion on each line the cashier has not discounted by hand. */
        applyPromotions(order = this.current) {
            if (!order || order.refund_of || !this.promotions.length) return;
            const local = localTime(new Date(), this.settings.timezone || 'Asia/Baghdad');
            for (const line of order.lines) {
                if (line.manual_discount) continue;
                const product = this.productsById.get(line.product_id) ?? { id: line.product_id, category_id: null };
                const best = bestFor(this.promotions, product, line.quantity, line.unit_price, local);
                line.promotion_id = best?.promotion_id ?? null;
                line.promotion_name = best?.name ?? null;
                line.discount_percent = best?.percent ?? '0';
                line.discount_amount = best?.amount ?? 0;
            }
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
            if (original.customer_id) {
                order.customer_id = original.customer_id;
                order.customer = this.customers.find((c) => c.id === original.customer_id) ?? { id: original.customer_id, name: `#${original.customer_id}`, balance: 0 };
            }
            for (const l of original.lines) {
                if (parseFloat(l.refundable) <= 0) continue;
                const product = this.productsById.get(l.product_id);
                order.lines.push({
                    key: uuid(),
                    product_id: l.product_id,
                    name: l.name,
                    options: l.options ?? [],
                    uom: l.uom,
                    unit_price: l.unit_price,
                    quantity: String(-parseFloat(l.refundable)),
                    refundable: l.refundable,
                    discount_percent: l.discount_percent,
                    // The fixed discount follows the original line by quantity (the server does the same).
                    discount_amount: l.discount_amount ? divRound(l.discount_amount * fromMajor(String(l.refundable), 3), fromMajor(String(l.quantity), 3)) : 0,
                    promotion_id: l.promotion_id ?? null,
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
            for (const hook of this.beforePay) {
                try {
                    await hook(order);
                } catch {
                    // a module's extra step never stops a sale
                }
            }
            this.applyPromotions(order); // the clock may have moved past a happy hour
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
                channel: order.channel ?? null,
                total: priced.total,
                approvals: order.approvals,
                lines: lines.map((l) => ({
                    product_id: l.product_id,
                    quantity: l.quantity,
                    unit_price: l.unit_price,
                    discount_percent: l.discount_percent,
                    discount_amount: l.discount_amount || 0,
                    promotion_id: l.promotion_id ?? null,
                    option_ids: (l.options ?? []).map((o) => o.id),
                    note: l.note || null,
                    refunded_line_id: l.refunded_line_id ?? null,
                })),
                payments: payments.map((p) => ({ method_id: p.method_id, amount: p.amount, reference: p.reference ?? null, ...(p.foreign_amount ? { foreign_amount: p.foreign_amount, rate: p.rate } : {}) })),
            };
            // Saved on the device before anything else: the receipt only prints once the order is safe.
            await outbox.add(payload);

            const tendered = payments.reduce((s, p) => s + p.amount, 0);
            const change = order.refund_of ? 0 : Math.max(0, tendered - priced.total);
            const pricedAll = priceOrder(lines, order.discount_percent, this.settings.cash_rounding ?? 0, this.settings.rounding_mode ?? 'nearest');
            const done = {
                uid: order.uid,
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
                payments: payments.map((p) => ({ name: [this.paymentMethods.find((m) => m.id === p.method_id)?.name, p.label].filter(Boolean).join(' · '), amount: p.amount, tendered: p.amount })),
                change,
                customer: order.customer?.name ?? null,
                customer_phone: order.customer?.phone ?? null,
                open_drawer: payments.some((p) => ['cash', 'foreign_cash'].includes(this.paymentMethods.find((m) => m.id === p.method_id)?.type)),
            };

            // What the customer owes changes right away on this device.
            const credit = payments.filter((p) => this.paymentMethods.find((m) => m.id === p.method_id)?.type === 'credit').reduce((sum, p) => sum + p.amount, 0);
            if (order.customer && credit) {
                this.customers = this.customers.map((c) => (c.id === order.customer.id ? { ...c, balance: c.balance + credit } : c));
                kv.set('customers', this.customers).catch(() => {});
            }

            for (const hook of this.afterPay) {
                try {
                    hook(order, payments, pricedAll);
                } catch {
                    // never stops a sale
                }
            }
            this.discardOrder(order.uid);
            await this.refreshCounts();
            this.sync();
            return done;
        },

        async sync() {
            if (this.syncing || !(await outbox.count())) return;
            this.syncing = true;
            try {
                const results = await outbox.flush(route('pos.orders.sync'), this.settings.sync_batch ?? 50);
                this.online = true;
                if (results.length) setTimeout(() => this.heartbeat()); // the server should know this device is clear
                return results;
            } catch (e) {
                if (!e.response) this.online = false;
            } finally {
                this.syncing = false;
                await this.refreshCounts();
            }
        },

        async refreshCounts() {
            try {
                this.pendingCount = await outbox.count();
                this.rejectedCount = await outbox.rejectedCount();
            } catch {
                // IndexedDB unavailable
            }
        },

        // ---- session ----
        async openSession(openingCash) {
            const { data } = await axios.post(route('pos.sessions.open', this.config.id), { opening_cash: openingCash });
            this.session = data.session;
            await this.saveSnapshot();
            this.heartbeat();
        },
        async closeSession(countedCash, reason, force = false) {
            await this.sync();
            if (await outbox.pendingForSession(this.session.id)) throw new Error('pending');
            await this.heartbeat();
            const { data } = await axios.post(route('pos.sessions.close', this.session.id), { counted_cash: countedCash, reason, device_id: deviceId(), force });
            this.session = null;
            await this.saveSnapshot();
            this.orders = [emptyOrder()];
            this.currentUid = this.orders[0].uid;
            return data.report;
        },
    },
});

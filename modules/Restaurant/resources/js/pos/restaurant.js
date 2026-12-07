import { defineStore } from 'pinia';
import axios from 'axios';
import { sound } from '@/sound';
import { priceOrder } from '@modules/Pricing/resources/js/pricing';
import { groupsFor, ticketLines, unsentCount } from '../options';
import { printKitchenTickets } from '../kitchen-print';

const newUuid = () => (crypto.randomUUID ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(16).slice(2)}`);
const fingerprint = (order) => JSON.stringify([ticketLines(order.lines), order.ticket?.guests ?? 0]);
export const isDirty = (order) => !!order?.ticket && order.ticket.saved !== fingerprint(order);
const toast = (type, message) => window.dispatchEvent(new CustomEvent('toast', { detail: { type, message } }));

/**
 * The restaurant part of the cashier screen: the floor plan, table bills kept
 * on the server (so waiters and other screens see them), sending to the kitchen,
 * and picking product options.
 *
 * A table's bill is loaded into one of the cashier's order tabs; the tab's uid is
 * the bill's uuid, so the paid order closes the bill on the server, even when it
 * is synced later.
 */
export const useRestaurant = defineStore('restaurant', {
    state: () => ({
        pos: null,
        configId: null,
        floors: [],
        stations: [],
        options: { groups: [], products: {} },
        tickets: [],          // open bills of this register (summaries, no lines)
        view: null,           // 'floor' when the floor plan is shown
        floorId: null,
        mode: null,           // null | 'move' | 'merge': the next table tapped is the target
        picker: null,         // { product, groups, resolve }
        splitting: false,
        busy: false,
        loadedAt: null,
        labels: {},
        pendingApproval: null, // { permission, kind } for the screen's PIN dialog
    }),

    getters: {
        hasFloors: (s) => s.floors.length > 0,
        currentTicket() {
            return this.pos?.current?.ticket ?? null;
        },
        ticketsByTable: (s) => {
            const map = {};
            for (const t of s.tickets) if (t.table_id) (map[t.table_id] ??= []).push(t);
            return map;
        },
        unattached: (s) => s.tickets.filter((t) => !t.table_id),
    },

    actions: {
        init(pos, data, config, labels = {}) {
            this.pos = pos;
            this.configId = config.id;
            this.floors = data.floors ?? [];
            this.stations = data.stations ?? [];
            this.options = data.options ?? { groups: [], products: {} };
            this.floorId = this.floors[0]?.id ?? null;
            this.labels = labels;
            if (this.options.groups.length) pos.optionPicker = (product) => this.pickOptions(product);
            // Other parts of the screen (delivery orders) print kitchen tickets the same way.
            pos.printKitchen = (tickets) => printKitchenTickets(tickets, this.labels, pos.settings.receipt?.width);
            pos.beforePay.push((order) => this.beforePay(order));
            if (this.hasFloors) this.view = 'floor';
        },

        // ---- options ----
        pickOptions(product) {
            const groups = groupsFor(this.options, product.id);
            if (!groups.length) return Promise.resolve([]);
            return new Promise((resolve) => (this.picker = { product, groups, resolve }));
        },
        closePicker(options) {
            this.picker?.resolve(options);
            this.picker = null;
        },

        // ---- floor ----
        showFloor() {
            this.leaveCurrent();
            this.view = 'floor';
            this.refreshFloor();
        },
        async refreshFloor() {
            try {
                const { data } = await axios.get(route('pos.restaurant.floor', this.configId));
                // Food just became ready on a bill: ring, so the cashier looks up.
                const wasReady = new Set(this.tickets.filter((x) => x.ready).map((x) => x.uuid));
                if (this.loadedAt && data.tickets.some((x) => x.ready && !wasReady.has(x.uuid))) sound.play('notify');
                this.tickets = data.tickets;
                this.loadedAt = Date.now();
                this.pos.online = true;
            } catch (e) {
                if (!e.response) this.pos.online = false;
            }
        },

        /** A tap on a table: open its bill (or a new one), or finish a move / merge. */
        async tapTable(table, ticketUuid = null) {
            if (this.mode) return this.finishMode(table, ticketUuid);
            const open = this.ticketsByTable[table.id] ?? [];
            const uuid = ticketUuid ?? (open.length === 1 ? open[0].uuid : null);
            if (!uuid && open.length > 1) return; // the floor view lists them to pick from
            await this.openTicket(uuid, table);
        },

        /** Loads a bill into an order tab (or starts a new one on the table). */
        async openTicket(uuid, table = null) {
            const pos = this.pos;
            if (uuid) {
                const local = pos.orders.find((o) => o.uid === uuid);
                try {
                    this.busy = true;
                    const { data } = await axios.get(route('pos.restaurant.tickets.show', uuid));
                    if (local && isDirty(local)) {
                        pos.selectOrder(uuid); // unsaved changes on this device win; they are saved next
                    } else {
                        this.loadIntoTab(data.ticket);
                    }
                } catch {
                    if (!local) return toast('error', this.labels.offline ?? 'Offline');
                    pos.selectOrder(uuid);
                } finally {
                    this.busy = false;
                }
            } else {
                const order = pos.newOrder();
                order.uid = newUuid();
                pos.currentUid = order.uid;
                order.ticket = { uuid: order.uid, table_id: table?.id ?? null, name: table?.name ?? this.labels.takeaway ?? 'Takeaway', guests: 0, version: null };
                order.ticket.saved = fingerprint(order);
            }
            this.view = null;
        },

        loadIntoTab(ticket) {
            const pos = this.pos;
            let order = pos.orders.find((o) => o.uid === ticket.uuid);
            if (!order) {
                order = pos.newOrder();
                order.uid = ticket.uuid;
            }
            pos.currentUid = order.uid;
            order.lines = ticket.lines.map((l) => ({
                ...l,
                uom: pos.productsById.get(l.product_id)?.uom ?? 'unit',
                taxes: pos.productsById.get(l.product_id)?.taxes ?? [],
                price_overridden: false,
            }));
            order.ticket = { uuid: ticket.uuid, table_id: ticket.table_id, name: ticket.name, guests: ticket.guests, version: ticket.version };
            order.ticket.saved = fingerprint(order);
            pos.selectedKey = order.lines.at(-1)?.key ?? null;
            pos.applyPromotions(order);
        },

        /** Back to the floor: the bill is saved and its tab closed (the server keeps it). */
        async leaveCurrent() {
            const order = this.pos?.current;
            if (!order?.ticket) return;
            if ((!order.lines.length && !order.ticket.version) || (order.ticket.version && !isDirty(order))) {
                this.pos.discardOrder(order.uid);
                return;
            }
            if (await this.save(order)) this.pos.discardOrder(order.uid);
        },

        /** Saves the bill on the server; with send, what is new goes to the kitchen (and prints there). */
        async save(order = this.pos.current, send = false) {
            if (!order?.ticket) return false;
            const priced = priceOrder(order.lines, order.discount_percent, this.pos.settings.cash_rounding ?? 0, this.pos.settings.rounding_mode ?? 'nearest');
            try {
                this.busy = true;
                const { data } = await axios.put(route('pos.restaurant.tickets.save', order.ticket.uuid), {
                    config_id: this.configId,
                    table_id: order.ticket.table_id,
                    guests: order.ticket.guests,
                    total: priced.total,
                    version: order.ticket.version,
                    approval_token: order.approvals?.void ?? null,
                    send,
                    lines: ticketLines(order.lines),
                });
                const sent = Object.fromEntries(data.ticket.lines.map((l) => [l.key, l.sent]));
                for (const l of order.lines) l.sent = sent[l.key] ?? l.sent;
                order.ticket.version = data.ticket.version;
                order.ticket.name = data.ticket.name;
                order.ticket.saved = fingerprint(order);
                delete order.approvals?.void;
                if (data.kitchen?.length) {
                    await printKitchenTickets(data.kitchen, this.labels, this.pos.settings.receipt?.width);
                    if (send) toast('success', this.labels.sent ?? 'Sent to the kitchen');
                }
                return true;
            } catch (e) {
                const body = e.response?.data;
                if (e.response?.status === 409 && body?.ticket) {
                    toast('warning', body.message);
                    if (body.ticket.state === 'open') this.loadIntoTab(body.ticket);
                    else this.pos.discardOrder(order.uid);
                } else if (e.response?.status === 403 && body?.reason === 'void_not_allowed') {
                    this.pendingApproval = { permission: 'restaurant.void_sent', kind: 'void' };
                    toast('warning', body.message);
                } else if (!e.response) {
                    this.pos.online = false;
                    toast('error', this.labels.notSaved ?? 'Not saved: no connection');
                } else {
                    toast('error', body?.message ?? e.message);
                }
                return false;
            } finally {
                this.busy = false;
            }
        },

        send() {
            return this.save(this.pos.current, true);
        },

        async beforePay(order) {
            if (order.ticket && (unsentCount(order.lines) > 0 || isDirty(order))) await this.save(order, true);
        },

        setGuests(n) {
            const t = this.pos.current?.ticket;
            if (!t) return;
            t.guests = Math.max(0, n);
        },

        // ---- move, merge, split ----
        startMode(mode) {
            this.mode = mode;
            this.view = 'floor';
            this.refreshFloor();
        },
        cancelMode() {
            this.mode = null;
        },
        async finishMode(table, ticketUuid) {
            const order = this.pos.current;
            const mode = this.mode;
            this.mode = null;
            if (!order?.ticket) return;
            if (!(await this.save(order))) return;
            try {
                if (mode === 'move') {
                    const { data } = await axios.post(route('pos.restaurant.tickets.move', order.ticket.uuid), { table_id: table?.id ?? null });
                    this.loadIntoTab(data.ticket);
                } else {
                    const target = ticketUuid ?? (this.ticketsByTable[table?.id] ?? [])[0]?.uuid;
                    if (!target || target === order.ticket.uuid) return toast('warning', this.labels.pickOpen ?? 'Pick a table with an open bill');
                    const { data } = await axios.post(route('pos.restaurant.tickets.merge', order.ticket.uuid), { into: target });
                    this.pos.discardOrder(order.uid);
                    this.loadIntoTab(data.ticket);
                }
                this.view = null;
            } catch (e) {
                toast('error', e.response?.data?.message ?? e.message);
            }
        },

        /** take: { lineKey: quantity } moves to a new bill on the same table, opened in a new tab. */
        async split(take) {
            const order = this.pos.current;
            if (!order?.ticket || !(await this.save(order))) return;
            const moved = order.lines.filter((l) => parseFloat(take[l.key] ?? 0) > 0).map((l) => ({ ...l, quantity: String(take[l.key]) }));
            const movedTotal = priceOrder(moved, order.discount_percent, 0).total;
            try {
                const { data } = await axios.post(route('pos.restaurant.tickets.split', order.ticket.uuid), { take, moved_total: movedTotal });
                this.loadIntoTab(data.ticket);
                this.loadIntoTab(data.new);
                this.splitting = false;
            } catch (e) {
                toast('error', e.response?.data?.message ?? e.message);
            }
        },

        async cancelTicket() {
            const order = this.pos.current;
            if (!order?.ticket) return;
            if (!order.ticket.version) {
                this.pos.discardOrder(order.uid);
                this.view = 'floor';
                return;
            }
            try {
                const { data } = await axios.delete(route('pos.restaurant.tickets.cancel', order.ticket.uuid), { data: { approval_token: order.approvals?.void ?? null } });
                await printKitchenTickets(data.kitchen ?? [], this.labels, this.pos.settings.receipt?.width);
                this.pos.discardOrder(order.uid);
                this.showFloor();
            } catch (e) {
                if (e.response?.data?.reason === 'void_not_allowed') this.pendingApproval = { permission: 'restaurant.void_sent', kind: 'void' };
                toast('error', e.response?.data?.message ?? e.message);
            }
        },
    },
});

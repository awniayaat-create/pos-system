import { reactive } from 'vue';
import { priceFor } from '../pricelists';

/**
 * The cashier screen's price lists and order types. Which list prices an
 * order: the customer's own list, else the order type's, else the default.
 * The cashier can still pick another list for the order.
 */
export const pricing = reactive({ pos: null, lists: [], types: [], defaultId: null, customers: {} });

export function listFor(order) {
    if (order.pricelist_manual) return order.pricelist_id;
    const type = pricing.types.find((t) => t.id === order.order_type_id);
    return pricing.customers[order.customer_id] ?? type?.pricelist_id ?? pricing.defaultId ?? null;
}

export function setOrderType(order, type) {
    order.order_type_id = type?.id ?? null;
    order.order_type = type?.name ?? null;
    order.service_percent = type?.service_percent ?? '0';
    order.pricelist_id = listFor(order);
    pricing.pos.reprice(order);
}

export function setPricelist(order, id) {
    order.pricelist_manual = id !== null;
    order.pricelist_id = id;
    if (id === null) order.pricelist_id = listFor(order);
    pricing.pos.reprice(order);
}

export function install(pos, data) {
    pricing.pos = pos;
    pricing.lists = data.pricelists ?? [];
    pricing.types = data.order_types ?? [];
    pricing.defaultId = data.default_pricelist_id ?? null;
    pricing.customers = data.customer_pricelists ?? {};
    const byId = new Map(pricing.lists.map((l) => [l.id, l]));

    pos.priceResolver = (product, quantity, order) => {
        const list = byId.get(order.pricelist_id);
        return list ? priceFor(list.items, product, quantity) : null;
    };

    const fresh = (order) => {
        const type = pricing.types.find((t) => t.is_default) ?? null;
        if (type) setOrderTypeQuiet(order, type);
        else order.pricelist_id = listFor(order);
    };
    pos.newOrderHooks.push(fresh);
    // Orders already on the screen (the store booted first): empty ones take the defaults.
    for (const order of pos.orders) {
        if (order.refund_of) continue;
        if (!order.lines.length && !order.order_type_id) fresh(order);
        else if (!order.pricelist_manual && !order.pricelist_id) order.pricelist_id = listFor(order);
    }

    // A customer with their own list (wholesale) changes the prices.
    pos.$onAction(({ name, after }) => {
        if (name !== 'setCustomer') return;
        after(() => {
            const order = pos.current;
            if (!order || order.refund_of) return;
            order.pricelist_id = listFor(order);
            pos.reprice(order);
        });
    });
}

function setOrderTypeQuiet(order, type) {
    order.order_type_id = type.id;
    order.order_type = type.name;
    order.service_percent = type.service_percent ?? '0';
    order.pricelist_id = listFor(order);
}

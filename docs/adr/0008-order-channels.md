# 0008 — Order channels, call center and drivers

## Context
Restaurants in Iraq take many orders from delivery apps (Talabat, Toters, Lezzoo) and by phone.
Those orders must reach the kitchen, respect sold out items, and end up as normal paid orders so
stock, reports and the cash drawer stay right.

## Decision
- **Sold out ("86")** is `products.available` in Catalog. `ProductCatalog::setAvailable()` audits it and fires
  `ProductAvailabilityChanged`. The cashier, the waiter app, the call center and every channel's menu feed hide or refuse it.
- **Channels module** keeps `channels` (one per app, phone, website) and `channel_orders`.
  A channel order is priced at the shop's own prices (delivery fee = the product with SKU `channels.delivery_fee_sku`).
  States: `new → accepted → ready → out → delivered`, or `cancelled` before it leaves.
  Accepting sends it to the kitchen through `Orders\Contracts\KitchenQueue` (Restaurant answers with its stations);
  when the kitchen bumps every ticket, Restaurant fires `Orders\Events\KitchenOrderReady` and the order becomes ready.
- **Money is always taken at a register.** The cashier loads the channel order into an order tab whose uid is the
  channel order's uuid and which carries `channel`; `OrderPaid` with that uuid marks the channel order paid.
  App-paid orders are settled in one tap with the channel's payment method.
- **Apps** call `/api/v1/channels/{code}/menu|orders` with the channel's key as a bearer token (stored encrypted,
  shown once). We push `menu.availability` and `order.state` to the channel's webhook, signed with
  `X-Nuqta-Signature` = HMAC-SHA256 of the body with the key. Sending is queued.
- **Delivery module**: call center (caller by phone, saved addresses, repeat last order), drivers (optionally linked
  to a user with the `driver` role, who gets `/driver` on the phone), dispatch board, and `delivery_runs` that record
  what cash each driver collects. That cash is paid in at the register ("To collect"), so there is one source of truth.

## Consequences
- The real apps have no public order API in Iraq today; a middleware (or the app, when it offers one) posts to our API.
- Promotions apply when the order is paid at the register, so the paid total can be lower than the quoted one.
- Phone orders taken at a head office for a branch are not routed yet (one server = one kitchen).

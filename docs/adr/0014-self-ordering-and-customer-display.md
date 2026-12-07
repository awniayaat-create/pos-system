# 0014: Self-ordering (QR menu, kiosk) and the customer display

## Self-ordering (`modules/SelfOrder`)
An ordering point is a table, a kiosk or a counter poster with a random token; its public link `/s/{token}` is
the only key (no login), and a new token cuts off old prints when a photo of the QR code goes around. Links can be
switched off one by one, or all at once with `self_order.enabled`. The menu comes from `ProductCatalog::posCatalog()`
(variants picked after their parent, sold out shown greyed, prices hidden with `self_order.show_prices`).

A customer's order becomes a **channel order** on the `self` channel (`ChannelOrders::place`, made on first use
with the new `ChannelOrders::ensureChannel`). That reuses everything ADR 0008 built: the cashier's channel bar,
accepting into the kitchen (or `auto_accept` on the channel), throttling when the kitchen is busy, and payment at a
register through an order tab with the channel order's uuid. Iraqi customers pay at the counter or to the waiter,
so self-ordering takes no payment. The customer's phone polls `/s/{token}/orders/{uuid}` for the state.
Kiosks ask "eat here or take away" first, take a name to call, and reset after the order.

## Customer display (`modules/CustomerDisplay`)
The cashier screen sends what the customer should see (lines, totals, order type, then "thank you" and the change)
to `/pos/registers/{id}/display` on the same computer through a `BroadcastChannel` (no server, works offline).
For a tablet facing the customer, the cashier turns on "another device" (kept per browser) and the screen also
posts the state to the server (cache, 12 hours); the tablet opens a **signed** link from the QR code and polls it.

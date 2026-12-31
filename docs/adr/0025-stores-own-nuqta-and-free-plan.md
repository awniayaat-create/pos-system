# 0025. A store's own Nuqta linked to Wameed, and the free plan

## Context
The owner wants every Wameed store to be offered its own Nuqta, free or cheap, as a reason to join. One install is one business
(there is no `company_id` anywhere, whatever `docs/PLAN.ar.md` 18.4 says), so a store gets a copy of its own. It must not enter its
products twice, and an app order must reach its own cashier.

## Decision
### The link
- **The store's copy calls, Wameed answers.** A shop's computer sits behind a home router, so nothing calls it. `modules/WameedLink`
  (the store's side) runs `wameed:sync` every 15 seconds; `modules/Market` has the other side at `/api/v1/market-link/*`.
- **One code to paste** (`WMD1.…`: address and key) from `/admin/market/sellers`. Only the key's hash is kept there; the store keeps it
  encrypted. A new code stops the old one. A key opens one store only.
- **The menu goes up** once the shop has picked its categories, whole, when it changed. Items are matched by the store's product id
  (`market_link_items`), the first time by name. New items, prices and photos go through `SubmitChange`, so they wait for approval like
  a seller's; sold out and taken off count at once. Only what the store changed is sent for approval again. While linked, the partners'
  app cannot edit items (it could still mark one sold out), or the tills would change them back.
- **Orders come down** as orders of the channel `wameed` (`ChannelOrders::takeIn`): at the customer's price, never refused for being sold
  out or busy, an unknown item as "other item". The till's steps go back through `wameed_orders.want`, written down before they are sent.
  The driver's steps come in. A cancellation at Wameed wins over an acceptance that arrived later.
- **Money**: a delivery is "paid" for the store (the driver collects for Wameed, which owes the store: `Dues`), at the food less the
  store's own offer. A pickup is paid at the store.
- Left out of the menu: weighed products, products without a price, and those whose tax is added on top.
- Extras (option groups) are not sent.

### The free plan
- When a trial or a paid period ends, a copy goes over to the free plan instead of stopping (`subscription.free`, off with
  `SUBSCRIPTION_FREE=false`): one register, and the pages of the listed modules are locked (`Subscription::locks`).
- Locked modules are not unloaded: their data and listeners go on, so nothing is missing after paying. The cashier screen (`pos/*`) is
  never locked.

## Consequences
- An app order needs the internet at the store; without it the partners' app on a phone still shows it.
- Every store is a separate copy to host and update. A database per store in one install is the next step if the pilot works.
- The paid plans still differ only in registers.

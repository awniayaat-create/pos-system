# 0021. Delivery apps for customers, drivers and restaurants

## Context
The owner wants delivery apps like Talabat and the local ones, for Android and iPhone, tied to this system: the restaurants'
menus come from the catalog, and an order from the app reaches the kitchen, the drivers and the register.

## Decision
- `modules/Market` keeps what the system did not have: the app's customers, their addresses, stores (which categories, hours,
  area, fees), banners and codes. Products, prices, options and stock stay where they are.
- **An app order is a channel order** on the channel `qalaa` (`Channels\Contracts\ChannelOrders`). The cashier's board, the
  kitchen, the drivers and the payment work as for any other delivery app. `MarketOrder` keeps only the customer's side.
- The customer pays the price they saw: the server checks the total at ordering, and the register takes the agreed prices
  (`Orders\Contracts\AgreedPrices`) when that order is paid. The delivery fee and errands are service lines.
- **Customers have their own accounts and tokens** (`market_accounts`), never Sanctum ones: nothing a customer holds opens the
  staff API. The number is proved by a code over WhatsApp or SMS when the shop has set one of them up; otherwise not.
- The partners' app uses staff accounts: `driver` users, and users tied to a store (`market.store`).
- Drivers can take ready orders themselves (`delivery.driver_pool`), and send their place while on shift; a customer sees it
  only while their own order is on its way.
- One Flutter project (`mobile/delivery`) with two entry points and Android flavors; the iPhone project is switched by a
  script in CI. A demo build (`DEMO=true`) answers the API inside the app.

## Consequences
- The apps poll (5 to 15 seconds). Push notifications need the owner's Firebase project; the stores need Play and Apple accounts.
- A promotion added at the register can lower a total below what the app said, never raise it.
- Cash only for now. Wallets (`modules/Wallets`) can be added at checkout later.

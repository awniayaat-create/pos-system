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

## Addition: the app's services (2026-12-30)

- **Points** are a ledger (`market_points`); the balance is its sum. An order earns once, when it is delivered or paid at the register,
  whichever comes first (unique `order_uuid`). Enough points buy a free delivery code. They are apart from `modules/Loyalty`, whose
  points are money off at the register for customers the cashier knows.
- **Wheel of luck**: the server draws by weight and the phone only shows it. One turn a day per phone number (its hash), so remaking
  an account does not give another. Prizes are delivery codes or points: food prices stay as the register knows them. No purchase is needed.
- **Codes of one customer** are ordinary coupons with `account_id`, used once; a cancelled order gives them back.
- **Job seekers** are 18 or older and show only once a manager approves; every change is looked at again. The phone number is not in the
  list: a signed-in customer asks for one at a time, with a limit per hour. Customers can report a profile.
- **Join us** collects requests from drivers and shops. Accepting one does not make an account: a manager adds the driver or the store.

## Addition: after the order, and the name (2026-12-30)
- The apps are called **وميض للتوصيل** (Wameed delivery) and **وميض شركاء**. The mark is the letter و as a comet with a flash
  in its eye (`mobile/delivery/lib/core/brand.dart`; launcher icons are drawn from it by `tool/render_icons.dart`). The channel code
  `qalaa`, the package ids `iq.qalaa.*` and the signing key keep their names, so installed apps update in place.
- **A problem with an order** (`market_problems`): one per order, within 14 days, with a photo on the private disk that only the
  management opens. The answer can carry a discount code. Deleting the account deletes the photos.
- **Discounts on food**: a store's own offer, or a code that gives `food`; the better of the two counts, never both. The discount is
  spread over the lines of the channel order, and the register keeps it as agreed (`AgreedPrices::discountsForOrder`).
- **Invitations** (`market_invites`): the friend's code at sign-up, the inviter's after the friend's first delivered order. Once per
  phone number, at most 20 rewards in 30 days.
- **Weekly orders** (`market_repeats`, `market:repeats` every 5 minutes): placed one hour ahead. A higher total than agreed is
  never ordered: the customer is told and agrees to the new one first.
- **Notices** (`market_notices`) are kept on the server and shown in the app while it is open. They are what a push would carry later.
- **The courier and the letter** (`mobile/delivery/lib/core/ride.dart`): one drawing in code, used by the opening (3 seconds, a tap skips it), the
  waiting page (`RideLoader`) and the cover while an order is sent (`RideCover`). With reduced motion it stands still.

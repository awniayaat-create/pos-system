# Nuqta POS — guide for contributors and AI agents

Self-hosted point of sale similar to Odoo POS. Laravel 13 + Inertia + Vue 3 + Tailwind + MySQL.
The full plan (Arabic) is `docs/PLAN.ar.md`; decisions are in `docs/adr/`.

## Architecture
- **Modular monolith.** Features live in `modules/<Name>` (see `modules/README.md`). The core in `app/Core` has
  the registries: modules, permissions, settings, menu, hooks, plus `Money` and `Audit`.
- Modules talk to each other only through `Contracts`, `Events`, `Enums`, `Support`, `Data`. `ArchitectureTest` enforces it.
- **Money is integers** in minor units (`App\Core\Money\Money`, JS twin `resources/js/pos-app/engine/money.js`). Never floats.
- **Stock is a ledger** of moves; quantities on hand are a cache updated in the same transaction.
- **Reports keep their own read model** (`report_*` tables) fed by `OrderPaid`, in the shop's local time (`pos.timezone`). Rebuild with `php artisan reports:rebuild`.
- **One English key, one meaning**: all `lang/ar.json` files merge into one table; `TranslationsTest` fails on a key translated two ways.
- Paid orders are never edited; corrections are refunds linked to the original.
- Sensitive actions are written with `App\Core\Audit\Audit::log()`.

## Offline and devices
- The cashier screen (`modules/Orders/resources/js/pos`) keeps paid orders in IndexedDB (`outbox.js`) and works
  offline through `public/pos-sw.js`. See `docs/adr/0006-offline-cashier-and-hardware-bridge.md`.
- Apps use `/api/v1` with Sanctum tokens; every cashier endpoint exists in a module's `routes/api.php` too.
- `hardware-bridge/` (Rust) prints receipts drawn by the browser (`modules/Receipts/resources/js/raster.js`).
  Run `cargo test` there when you change it. Named printers (`[printers.kitchen]`) take kitchen tickets.
- Modules add to the cashier screen through `resources/js/pos-extension.js` (`{ enabled, setup, Layer, HeaderButton, OrderBar }`,
  loaded by `modules/Orders/resources/js/pos/extensions.js`) and to its props through the `pos.bootstrap` hook. Restaurant is the example.

- `modules/BranchSync`: branch servers send orders (outbox) and stock to a head office and take its catalog by SKU
  (`php artisan branch:sync`, every 5 minutes). See `docs/adr/0007-branch-sync.md`.

- `modules/Channels` + `modules/Delivery`: delivery apps, phone orders, drivers. A channel order is paid at a register
  through an order tab whose uid is its uuid (`channel` on the order). Sold out = `products.available`. See `docs/adr/0008-order-channels.md`.

- `modules/Recipes`: a dish with a recipe takes its ingredients from stock (`Inventory\Contracts\StockComponents`); central
  kitchen batches and waste go through `Inventory\Contracts\StockOperations`. See `docs/adr/0009-recipes-and-central-kitchen.md`.

- `modules/Purchasing` (orders, receiving through `StockOperations::receive`, supplier bills), variants
  (`products.parent_id`), lots with FEFO (`stock_lots`, in `StockLedger`), `modules/Wallets` (QR, transfer number,
  gateways in `Services/Gateways`: ZainCash v2 + legacy, Qi Card; `Gateways::get($wallet)`) and the manager app (`/manager`, hook `manager.sections`). See `docs/adr/0010-purchasing-lots-wallets-manager.md`.

- Iraqi dinar: cash totals round (`pricing.cash_rounding`, default 250 for IQD; `pricing.rounding_mode` nearest/down/up),
  in both pricing twins. The cashier screen below `lg` shows products or cart with a tab bar.
- Printers: `model` in `bridge.toml` (xprinter-80/58, sunmi-80/58, generic) sets width, cutter, band size.
  Hands-on device checks: `docs/hardware-checklist.ar.md`.

- Kurdish (Sorani, `ckb`): every `lang/ar.json` has a `ckb.json` twin; `TranslationsTest` checks it covers every key.
- SMS (`modules/Messaging/Services/Sms.php`, http or twilio driver): off, fallback after the cloud, or always.
- Subscriptions (`config/subscription.php`, off unless `SUBSCRIPTION_ENABLED`): Ed25519 codes `NQ1.…` checked by
  `App\Core\Subscription`, `EnsureSubscription` middleware, `subscription:keys` / `subscription:issue`. See `docs/adr/0011-subscriptions-kurdish-sms.md`.
- `mobile/waiter`: the Nuqta app (Flutter; Android, iPhone, Windows): home of screens from `GET /api/v1/app/screens`, native tables,
  other screens in a web view signed in by `POST /api/v1/app/link` → `/app/open` (`AppScreenController`). Built by
  `.github/workflows/apps.yml` and published on `/download` (`App\Support\AppReleases`, `public/downloads`). See `docs/adr/0020-nuqta-app-windows-iphone.md`.
  Waiter part on `GET /api/v1/pos/restaurant/waiter` + the ticket API; `flutter analyze && flutter test`,
  builds in `apps.yml`.
  It has the 3D hall (`lib/floor3d`: pure geometry + a CustomPainter, pins as widgets), a guided tour (`lib/tour.dart`) and
  the cashier's sounds drawn as WAV in Dart (`lib/sound_synth.dart`, played by `audioplayers`; shop defaults come as `sound`).
- Vendor server (`SUBSCRIPTION_VENDOR`): public `/signup` and `/admin/shops` to issue codes (`SubscriptionCode::issue`).
- User guide: `resources/docs/guide.ar.md` at `/help`. Tax report (`report_sales_taxes`) and the accountant's workbook
  (`App\Core\Export\Xlsx`, `/admin/reports/accounting.xlsx`). See `docs/adr/0012-signup-guide-tax-export.md`.

- `modules/Pricelists` (price lists by product/category/quantity, customers' lists, order types with a service charge)
  and `modules/Combos` (one item per group, sold as item lines sharing the combo price), via `Orders\Contracts\OrderPricing`
  and `ComboMenus`; tips on `pos_orders.tip`. See `docs/adr/0013-pricelists-combos-order-types-tips.md`.
- `modules/SelfOrder` (public `/s/{token}` menu for table QR codes and kiosks, orders become `self` channel orders)
  and `modules/CustomerDisplay` (BroadcastChannel to a second window, signed link for a tablet). See `docs/adr/0014-self-ordering-and-customer-display.md`.

- `modules/Staff` (clock in/out by PIN at a register, monthly hours, commission per order on `OrderPaid`) and
  `modules/Serials` (serial/IMEI per unit, warranty months, `pos_order_lines.serials`, cashier `pos.payChecks` and the
  `LineInfo` slot). See `docs/adr/0015-staff-attendance-serials-warranty.md`.

- `modules/Accounting` (Iraqi unified chart, journal posted by `Ledger::post` from `OrderPaid`, `CustomerPaid`,
  supplier bills/payments; statements, bank reconciliation) and `modules/Invoices` (quotations → invoices, posting through
  `StockOperations::deliver` and `CustomerStatements::charge`). ZATCA QR: `App\Core\Zatca\ZatcaQr` + `resources/js/zatca.js`.
  See `docs/adr/0016-accounting-invoices-zatca.md`.

- `modules/Reservations` (bookings per table on a timeline, WhatsApp confirm/remind via `MessageSender`, public `/book`,
  tables via `Restaurant\Contracts\TableDirectory`) and the warehouse app `/stock-app` (Inventory: lookup, scan counts,
  receiving; modules add modes with the `stock_app.modes` hook, Purchasing adds purchase orders). See `docs/adr/0017-reservations-warehouse-app.md`.

- `modules/Labels`: price/barcode labels drawn by the browser (`resources/js/layout.js`, `paint.js`, `symbology.js`), templates
  in `label_templates`, A4 sheets or rolls through the print dialog, or TSPL label printers through the bridge (`POST /label`,
  `model = "xprinter-label"`). Sources: `?products=id:qty`, categories, `products.price_changed_at`, hook `labels.source`
  (Purchasing). See `docs/adr/0018-label-printing.md`.

- `php artisan market:sample --password-hash=…` fills the delivery app with sample stores, photos (`Database/Seeders/photos`, credited at `/photo-credits`)
  and orders; `--remove` takes them away. On the live server: `server-task.yml`, tasks `sample` / `sample-remove`. App icons: two-tone SVG in
  `mobile/delivery/assets/icons` (`Art`), three line weights each.
- `modules/Market` (app customers with their own tokens, stores, addresses, banners, codes, errands) is the server of
  `mobile/delivery`: Flutter, two apps from one code (`lib/main.dart` customers, `lib/main_partner.dart` drivers and restaurants;
  flavors `customer`/`partner`; `DEMO=true` answers itself from `lib/demo`). An app order is a channel order on `qalaa`; prices the
  customer agreed to hold at the register (`Orders\Contracts\AgreedPrices`). Drivers' pool and place: `modules/Delivery`
  (`DriverTracking`). `flutter analyze && flutter test`; builds in `delivery-apps.yml`. See `docs/adr/0021-delivery-apps.md`.

- The app's services (`Market`: `ServiceController`, `/admin/market/services`): points (`market_points` ledger, earned on the
  `delivered`/`paid` event once per order), wheel of luck (`SpinWheel`: drawn on the server, once a day per phone number), own codes
  (`market_coupons.account_id`), job seekers (approved first, phone only through `workers/{id}/contact`), join requests. Each has a `market.*` switch.
- After the order (`Market`: `CareController`): problems with a private photo, notices, invitations, weekly orders (`market:repeats`), a store's
  offer and food codes (better one counts; `AgreedPrices::discountsForOrder` at the register). The apps are named "وميض" (Wameed); the channel
  code `qalaa`, package ids and signing key keep the old name on purpose.
- Outside sellers (`Market`: `SellerController` for the partners' app at `/api/v1/partner/stores/{id}/…`, `/admin/market/sellers`): role `seller`, a phone and a
  one-time code (`AccessCodes`); what they enter is a `market_changes` row until approved (`SubmitChange` → `ApplyChange` →
  `Catalog\Contracts\ProductEditor`), whole menus from Excel (`ImportMenu`), account in the append-only `market_dues` (`Dues`). App side:
  `mobile/delivery/lib/partner/seller.dart`. See `docs/adr/0022-sellers-photos-drive.md`.
- The delivery apps in the browser: `mobile/delivery/tool/web.sh` builds `/wameed/` and `/partners/`, `delivery-apps.yml` uploads them to `webapps/` on the
  server (`AppReleases::web()`, `deploy/aws/nginx.conf`); `lib/core/wide.dart` keeps a phone's width on a computer. Printing: `lib/core/print` draws a
  `Slip` and sends it by the system's window/PDF, Wi-Fi (9100), Bluetooth or the hardware bridge. See `docs/adr/0023-delivery-web-and-printing.md`.
- Photos: always save through `App\Core\Photos\PhotoStore` (small WebP on the public disk, no EXIF) and link with `PhotoStore::url` (optional CDN address).
  `/admin/photos`: Google Drive (scope `drive.file`) keeps originals (`photos:backup`) and a nightly encrypted database copy (`backup:drive`).
- `modules/WameedLink`: a store's own copy of Nuqta linked to Wameed: `wameed:sync` (every 15 s) sends its menu and takes app orders into the channel
  `wameed` (`ChannelOrders::takeIn`); the other side is `Market` (`LinkController`, `ReceiveMenu`, `LinkedOrders`, `/api/v1/market-link/*`). Free plan:
  `subscription.free`, `Subscription::locks`. Both ends are tested in `tests/Feature/WameedLinkTest.php`. See `docs/adr/0025-stores-own-nuqta-and-free-plan.md`.

## Deploying
- `deploy/aws/`: one server (Lightsail/EC2) with Docker Compose: app (nginx + PHP 8.3), worker, scheduler, MySQL, Caddy (HTTPS).
  `sudo bash deploy/aws/install.sh <domain> --email=<owner>` installs or updates; guide in `deploy/aws/README.ar.md`.
  First owner: `php artisan pos:owner <email>`.
- Live server (shared AWS host, https://pos.azoclinic.duckdns.org): every push to `main` deploys through
  `.github/workflows/deploy-aws.yml` (`docker-compose.shared.yml`, `shared-deploy.sh`). One-off jobs: `server-task.yml`
  (status, `demo` = `php artisan pos:demo`, demo shop with random passwords).

## Front end
- Use the design system in `resources/js/ui/components` (`UiButton`, `UiInput`, `UiTable`, ...) and the tokens
  in `resources/js/ui/tokens/tokens.css`. No raw colours (`bg-indigo-600`); use `bg-primary`, `text-muted`, `border-line`.
- The look is Wameed's (ADR 0024): `.on-wall` for anything on the coloured wall, `.on-surface` for a white island in it, `bg-gold` only for
  selling, `ui-stats` for rows of `UiStatCard`, `UiArt` for two-tone drawings. Menu items name a space (`group`, one of `MenuRegistry::GROUPS`,
  drawn in `resources/js/ui/spaces.js`) and maybe a `section`; daily work first, `Setup` last.
- RTL first: logical utilities (`ms-`, `me-`, `ps-`, `start-`, `text-start`), never `ml-`/`left-`.
- Text through `useTrans().t('English text')`; Arabic in `lang/ar.json` or the module's `lang/ar.json`.
- Module pages render as `Inertia::render('Module::Path/Page')`.

## Commands
- `php artisan test` (PHPUnit), `npm test` (Vitest), `./vendor/bin/pint` (format), `npm run build`.
- Demo data: `php artisan migrate:fresh --seed` → `owner@nuqta.test` / `password`.

## Conventions
- Thin controllers; validation in FormRequests or `$request->validate`; work in `Actions` (one verb each, e.g. `PayOrder`).
- Every financial write inside `DB::transaction`, events dispatched after commit.
- Every feature ships with feature tests.

- Sounds: `resources/js/sound` (Web Audio cues, no files; `sound.play('scan')`, `useSound()`), shop defaults `sound.*`
  shared as `app.sound`, device choice in localStorage; cashier wiring in `Orders/resources/js/pos/sounds.js`. See `docs/adr/0019-cashier-sounds-and-3d-views.md`.
- 3D: `resources/js/three/stage.js` (lazy three.js stage, hotspots = HTML pinned to 3D points, picking, camera moves) and
  `layout.js` (pure geometry, tested). Restaurant floor in 3D: `Components/Floor3D.vue` + `three/floor-scene.js`, floors'
  `markers` (points of interest). Guided tours: `UiTour` (`resources/js/ui/components/tour.js`).
- `modules/StoreMap`: areas, fixtures (shelf/fridge/… with rotation, levels) and slots (product per level/position) in 3D;
  `/store-map` finder, `/admin/store-map` editor, cashier "Where is it?" (`pos.bootstrap`), warehouse app link mode.

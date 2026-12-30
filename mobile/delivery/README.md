# Wameed delivery apps (Flutter: Android, iPhone)

Two apps from one code base, in Arabic, right to left, by day and by night:

- **وميض للتوصيل** (`lib/main.dart`, `iq.qalaa.delivery`): customers browse the restaurants and shops, order, follow the
  driver on the map, send an errand (الفزعة), rate, and order again.
- **وميض شركاء** (`lib/main_partner.dart`, `iq.qalaa.partner`): signed in as a user of the system. A driver goes on shift,
  takes ready orders, calls, opens directions, collects the cash. A restaurant accepts with a time, marks ready, goes busy,
  marks dishes sold out.

The server is `modules/Market` (customers and restaurants) and `modules/Delivery` (drivers). An app order is a channel order
(`qalaa`), so it also shows on the cashier's board, in the kitchen and with the drivers. See `docs/adr/0021-delivery-apps.md`.

```
flutter pub get && flutter analyze && flutter test
flutter run --flavor customer -t lib/main.dart --dart-define=SERVER=http://10.0.2.2:8000
flutter run --flavor partner -t lib/main_partner.dart --dart-define=SERVER=http://10.0.2.2:8000
flutter build apk --release --flavor customer -t lib/main.dart --dart-define=DEMO=true   # answers itself, no server
```

| Folder | What is in it |
|---|---|
| `lib/core` | colours (`theme.dart`), the citadel mark and battlements (`brand.dart`), shared widgets and movement, map, API, models |
| `lib/customer`, `lib/partner` | the two apps; `state.dart` of each keeps what it knows |
| `lib/demo` | the API answered inside the app from `assets/demo/demo.json` (a copy of the Market seeder's): orders move by themselves |
| `tool/render_icons.dart` | draws all launcher icons from the mark: `flutter test tool/render_icons.dart` |
| `lib/core/print` | receipts, kitchen slips and statements, drawn once for rolls and A4; the printer page |
| `tool/web.sh` | both apps for the browser, as `/wameed/` and `/partners/` serve them |
| `tool/ios_partner.sh` | turns the iPhone project into the partners' app before its build (CI) |

Things to keep:

- Movement asks `context.still` first: a phone set to reduce motion shows things in place.
- A tap that places an order carries a key kept until the cart changes, so a lost answer never orders twice.
- The app shows the server's price (`quote`); if it moved meanwhile, the server refuses and the new one is shown.
- Map tiles come from the shop's setting `market.map_tiles` (OpenStreetMap by default, fine for a small shop; use a paid
  tile service when the app grows).

`.github/workflows/delivery-apps.yml` builds the APKs and unsigned IPAs and, from `main`, puts them on `/download`.
The IPA installs with Sideloadly or AltStore until there is an Apple Developer account. Orders ring while the app is open
(and, for a driver on shift, with the screen off); waking a closed app needs push notifications, which need a Firebase project.

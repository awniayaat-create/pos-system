# 0017 — Table reservations and the warehouse barcode app

## Context
Restaurants in Iraq take most bookings by phone and WhatsApp, often for occasions (birthdays, family dinners), and
expect a confirmation message. Shops and warehouses want stocktakes and receiving done from a phone or a cheap
Bluetooth scanner instead of a desktop page.

## Decision
- `modules/Reservations` (requires Restaurant, Messaging). Bookings are stored in UTC (`starts_at`) with a duration;
  the admin page shows a timeline per table in the shop's local time. Tables come from the new
  `Restaurant\Contracts\TableDirectory`. A table cannot hold two active bookings that overlap; `auto_table` picks the
  smallest free table that fits the party.
- Statuses: booked → confirmed → seated → completed, or cancelled / no_show. Confirm and cancel send a WhatsApp message
  through `MessageSender`; when the Cloud API is not set up the page opens a wa.me link instead.
- `reservations:remind` (every 10 minutes) sends reminders `reservations.remind_hours` before, only when
  `MessageSender::automatic()` is true.
- Public booking `/book` only when `reservations.online` is on; guests get a status link with a token and can cancel.
- The cashier screen shows today's bookings through `pos-extension.js` (`pos.bootstrap` adds `reservations`).
- Warehouse app `/stock-app` (Inventory): mobile tabs for lookup, counting (blind counts, scan adds one), receiving
  and, through the `stock_app.modes` hook, receiving purchase orders (Purchasing). Scanning works with keyboard-wedge
  scanners and with the camera through `BarcodeDetector` where the browser has it (Chrome on Android).

## Consequences
- Messages depend on the Messaging setup; without it staff send the wa.me link by hand.
- iPhone Safari has no `BarcodeDetector`; those users type or use a Bluetooth scanner.

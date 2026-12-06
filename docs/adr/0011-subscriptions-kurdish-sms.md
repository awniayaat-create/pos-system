# 0011: Subscriptions, Kurdish and SMS

## Subscriptions
A shop's copy works while it holds a **subscription code** signed by the vendor:
`NQ1.<base64url JSON>.<base64url Ed25519 signature>`, payload `{id, shop, plan, until, registers}`.

- The vendor keeps the private key (`SUBSCRIPTION_PRIVATE_KEY`) and signs codes with
  `php artisan subscription:issue "<shop>" --plan=pro --months=12`. Keys: `php artisan subscription:keys`.
- Every shop has only the public key (`SUBSCRIPTION_PUBLIC_KEY`) and checks the code offline: no
  call home, so it works in the offline edition and with the internet down.
- `App\Core\Subscription\Subscription::status()`: off, trial (first `trial_days` from the first
  check), active, grace (`grace_days` after the end: red banner, still selling), expired.
- Expired: `EnsureSubscription` sends every page to `/subscription` and answers 402 on the API,
  except what must never be lost: order sync, heartbeats, closing a session, branch sync, login.
- `registers` limits how many registers can be open at once (`OpenSession`).
- Off by default (`SUBSCRIPTION_ENABLED=false`): the vendor's own shop, the demo and the tests.

## Kurdish (Sorani)
Locale `ckb`, right to left, one `lang/ckb.json` beside every `lang/ar.json`. `TranslationsTest`
fails when a key has no Kurdish text or loses a `:placeholder`. IBM Plex Sans Arabic covers the
Kurdish letters (ڕ ڵ ۆ ێ ە).

## SMS
`Messaging` sends text messages for customers without WhatsApp: mode off, fallback (after a WhatsApp
Cloud failure) or always; driver `http` (any Iraqi SMS company: URL and JSON body with
`{to} {to_plus} {message} {from}`, optional key header) or `twilio`. Messages log `channel = sms`.

## Waiter app (Flutter)

`mobile/waiter` is an Android app for waiters on the same API as the web `/waiter` screen. One new call,
`GET /api/v1/pos/restaurant/waiter`, returns what the web page gets as props. The app does not price bills:
when a save has no `total`, `TicketController` prices it with `PriceCalculator` and the products' taxes, so
there is no third copy of the pricing rules. It has no offline queue: a waiter's save needs the server
(the cashier screen stays the offline-first part). CI builds the APK as an artifact, signed with the debug
key until the shop has a Play Store key.

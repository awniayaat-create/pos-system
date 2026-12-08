# Nuqta app (Flutter: Android, iPhone, Windows)

One app for the shop on Android, iPhone and Windows. After signing in it shows the screens the user's
role may open (`GET /api/v1/app/screens`): the waiter's tables are drawn by the app itself, the cashier,
kitchen, manager app, warehouse, store map and dashboard open in a web view signed in with a short-lived
link (`POST /api/v1/app/link`). A screen can be pinned to open when the app starts.

The waiter part: sign in to the shop's server, see the tables (free, taken, not sent,
ready), take an order with the dish options and a note for the kitchen, then save it or send it
to the kitchen. Arabic, Kurdish (Sorani) and English, right to left.

The tables open in a 3D hall by default (tables and chairs coloured by their bill, the floor's points of
interest from the dashboard, a pin above each table, drag to turn and pinch to zoom), with a tiles view
one tap away. A guided tour explains the screen the first time. The app rings and vibrates when food is
ready in the kitchen, on send/save and on errors, with the cashier's sounds (`lib/sound_synth.dart` draws
them as WAV, so there are no audio files); the shop's `sound.*` settings are the defaults, and each phone
can change them from the menu.

It uses the same API as the web waiter screen (`/waiter`):

| Call | What for |
|---|---|
| `POST /api/v1/auth/token` | sign in (email, password, device name) → token |
| `GET /api/v1/pos/restaurant/waiter?config=` | registers, menu, floors (tables with shape and place, markers), dish options, sound defaults |
| `GET /api/v1/pos/restaurant/floor/{config}` | open bills (every 15 seconds) |
| `GET/PUT /api/v1/pos/restaurant/tickets/{uuid}` | read and save a bill; `send: true` sends what is new to the kitchen |

The app does not price the bill: it sends no `total` and the server works it out with the taxes.
Taking back items the kitchen already has is left to a manager at the register.

## Build

```bash
flutter pub get
flutter analyze && flutter test
flutter build apk --release     # build/app/outputs/flutter-apk/app-release.apk
```

GitHub Actions (`.github/workflows/apps.yml`) builds the APK, an unsigned iPhone IPA and the Windows
installer (`windows/installer/setup.iss`, Inno Setup, installs WebView2 when missing). Builds from main go to
the server's `/download` page; the APK is signed with one key kept on the server so updates install in place.

The iPhone IPA is unsigned (no Apple Developer account yet): install it with Sideloadly or AltStore, or
sign it with the shop's own Apple account. For the App Store, add the account's certificates to the workflow.

The server address can be `https://pos.example.com`, or `pos.lan` / an IP for the offline edition
on the shop's network (plain http is allowed for those).

## Before publishing on Google Play

CI signs with the key in `~/nuqta-android-signing` on the server (`android/key.properties` + `app/release.jks`,
read by `android/app/build.gradle.kts`). For the store, enrol that key in Play App Signing and build
`flutter build appbundle`.

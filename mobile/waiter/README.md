# Nuqta waiter app (Flutter, Android)

The phone app for waiters: sign in to the shop's server, see the tables (free, taken, not sent,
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

GitHub Actions (`.github/workflows/waiter-app.yml`) builds the APK on every change and keeps it as
the `nuqta-waiter-apk` artifact.

The server address can be `https://pos.example.com`, or `pos.lan` / an IP for the offline edition
on the shop's network (plain http is allowed for those).

## Before publishing on Google Play

The APK is signed with Flutter's debug key. For the store, make an upload key
(`keytool -genkey -v -keystore upload.jks -keyalg RSA -keysize 2048 -validity 10000 -alias upload`),
add it to `android/key.properties` and `signingConfigs` in `android/app/build.gradle.kts`, and
build `flutter build appbundle`.

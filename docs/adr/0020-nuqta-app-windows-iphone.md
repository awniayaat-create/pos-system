# 0020. One Nuqta app for Android, iPhone and Windows

## Context
The shop owner wanted the system as an app on Windows and iPhone too (like Masmari's apps), next to the
Android waiter app, and the offline edition to carry the apps the way Masmari's does.

## Decision
- The Flutter app in `mobile/waiter` becomes **the Nuqta app** for Android, iPhone and Windows (one code base).
  After signing in it shows a home of the screens the user's role may open (`GET /api/v1/app/screens`).
  The waiter's tables stay native (3D hall, sounds); the cashier, kitchen, manager, warehouse, store map and
  dashboard open in a web view (system web view on phones, WebView2 on Windows), so each screen has one
  implementation and every web feature (offline cashier, printing bridge, sounds) comes along.
- The web view is signed in with `POST /api/v1/app/link`: a two-minute, single-use signed URL to `/app/open`
  (`AppScreenController`). It logs the web guard in as the token's user and redirects to the screen; the screen
  keeps its own permission checks. The nonce is spent in the cache, so a link copied from a log cannot be reused.
- A screen can be pinned to open when the app starts (a shop PC that is always the cashier); the Windows installer
  can also start the app with Windows.
- `.github/workflows/apps.yml` builds the APK (signed with one key kept on the server, `~/nuqta-android-signing`,
  so installed apps update in place), an unsigned IPA (no Apple account yet: Sideloadly/AltStore), and an Inno Setup
  installer for Windows that installs WebView2 if missing. Builds from `main` are uploaded to `/home/ubuntu/nuqta/downloads`
  (mounted read-only at `public/downloads`), merged into `releases.json`, and listed on the public `/download` page
  (`App\Support\AppReleases`, which only accepts `/downloads/...` paths).

## Consequences
- No App Store / Play Store listing yet: that needs the owner's Apple Developer and Play Console accounts.
- Windows 10 machines without WebView2 get it from the installer (needs internet once).

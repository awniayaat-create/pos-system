# 0019 — Cashier sounds and 3D views

## Context
Cashiers work by ear: a register beeps on every scan, rings on a sale and buzzes on a mistake, so their eyes stay on the
customer. Owners also asked for a 3D view of the restaurant floor and of the shop's shelves, with markers that point at
what matters (a table whose food is ready, where a product sits, a shelf running low).

## Decision
### Sounds (phase 1)
- `resources/js/sound`: cues are short lists of notes drawn with the Web Audio API (`cues.js`), so there are no audio
  files, nothing to cache for offline use, and three styles (classic, soft, digital) are just a change of wave and pitch.
- `SoundPlayer` (`player.js`) shares one `AudioContext`, created after the first gesture; every failure is silent so a
  sound never stops a sale. The same cue plays at most once per 60 ms (scanners that double-fire, bursts of toasts).
- Preferences: the shop's defaults are settings `sound.enabled|volume|theme|keys`, shared on every page as
  `app.sound`; a device's own choice (the speaker button in the cashier's top bar) is kept in `localStorage`
  (`pos.sound`) and wins.
- The cashier screen maps store actions to cues in one place (`Orders/resources/js/pos/sounds.js`, `$onAction`):
  scan, add, remove, paid, drawer on opening a session. Every `toast` event of type error/warning/success plays its cue,
  so errors are heard on every screen. The kitchen display, food ready on a table and new channel orders play `notify`.

### 3D restaurant floor (phase 2)
- three.js, loaded only when a 3D view opens (`defineAsyncComponent` + dynamic import), so the cashier bundle stays
  the same size for shops that never use it. The service worker still caches the chunk for offline use.
- `resources/js/three/stage.js` is the shared engine: renderer with soft shadows and ACES tone mapping, orbit / pinch
  controls that never go under the floor, studio lighting, tap picking (a tap, not a drag), smooth camera moves,
  render-on-demand (no frames while nothing moves) and **hotspots**: HTML elements a component renders itself that the
  stage pins to 3D points every frame, so markers stay sharp, translated, RTL-correct and clickable. Colours come from
  the design tokens (brand colour, dark mode). Devices without WebGL fall back to the 2D plan.
- `resources/js/three/layout.js` holds the geometry (grid → world, mirrored in RTL like the 2D plan; chairs per seat
  around round and long tables) and is unit-tested without WebGL.
- `Restaurant/resources/js/three/floor-scene.js` builds the hall: tiled floor, three walls (front cut away), tables,
  chairs whose cushions take the bill's state colour, a ring per table and a pulsing glow when food is ready.
- Floors gain `markers` (points of interest: entrance, kitchen, cashier, bar, restrooms, plants) on the same grid,
  edited on the floors page next to a live 3D preview and sent to the cashier and waiter apps.
- `FloorView.vue` switches 2D / 3D per device; `UiTour` (design system) is a guided tour with a spotlight, a pulsing
  beacon and Back / Next / Skip, remembered per device; it explains the 3D view the first time it opens.

### Store map: shelves and product locations in 3D (phase 3)
- `modules/StoreMap` (requires Catalog, Inventory): `store_areas` (a grid of 50 cm cells), `store_fixtures` (shelf,
  wall shelf, fridge, freezer, display table, pallet, checkout, entrance; position, footprint, rotation = the side the
  products face, levels, places per level) and `store_slots` (product on a level and position, optional refill
  minimum). Products come through `ProductCatalog`, quantities through `StockLevels`; a slot is "low" under its minimum,
  or when empty without one.
- `SaveAreaLayout` saves an area at once in a transaction (fixtures added, moved, removed, and their slots), refusing
  fixtures past the edge, places that are not on the fixture and two products in one place.
- `/store-map` (staff, phones and tablets): the shop in 3D, a search by name, SKU or barcode (on the device first, then
  `storemap.find`) that flies the camera to the place and pins a marker with fixture, level and position; fixture code
  markers carry the number of places to refill, and a side list says what to bring. `?product=ID` opens on a product.
- `/admin/store-map`: the editor (drag fixtures, turn them, fill levels by searching or scanning, live 3D preview).
- The cashier screen gets a "Where is it?" button (`pos-extension.js`, `pos.bootstrap` adds `storemap` once an area
  exists); the warehouse app gets a tab and a "Show on the shelves" link through `stock_app.modes` entries with `link`
  (a generic addition to the app: modes that are pages of their own).
- Geometry and lookups live in `store-layout.js` (tested in Node); `three/store-scene.js` builds the meshes.

## Consequences
- three.js adds a ~195 kB (gzip) chunk, loaded only by the 3D views and cached by the service worker.
- 3D needs WebGL; without it the floor falls back to the 2D plan and the store map keeps its lists and search.
- Store map data is read online (cashier "Where is it?" says so when offline).

## Waiter app (Flutter)

The Android waiter app (`mobile/waiter`) follows the same choices without a WebGL engine: the hall is drawn
by a `CustomPainter` from pure geometry (`lib/floor3d/geometry.dart`, the same grid and chair rules as
`resources/js/three/layout.js`), faces sorted far to near, and the pins are ordinary widgets placed at
projected points, so they stay sharp and tappable. Sounds are the same cue lists rendered to WAV bytes in
Dart and played with `audioplayers`; `GET /api/v1/pos/restaurant/waiter` returns the shop's `sound` defaults
(`App\Core\Sound\SoundDefaults`, shared with the web), and the phone keeps its own choice in its preferences.

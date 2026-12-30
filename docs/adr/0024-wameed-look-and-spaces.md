# 0024. The look of Wameed, and the back office in spaces

## Context
The owner asked for Nuqta to be redesigned and divided again in the manner of the Wameed apps. The side menu had grown to
more than sixty links in one long column; delivery sat under sales, users under system, purchases among the stock pages.

## Decision
- **One palette for both products**: cobalt, white and a yellow spark by day and by night, IBM Plex Sans Arabic for text and digits,
  rounder corners. It lives in `tokens.css`; the shop's own brand colour still replaces the cobalt (`brand.js` works out the night
  shade, the deep wall and readable text from it). The old default `#4f46e5` moves to the new one; a colour a shop chose stays.
- **The wall**: `.on-wall` redefines the tokens for whatever sits on the coloured rail, headers and hero, so the same components
  work there unchanged; `.on-surface` makes a white island inside it (search field, dropdown).
- **Gold is for one thing**: selling. It marks "Open POS" and the cashier in the phone's bar, nothing else competes with it.
- **Ten spaces** instead of a list: main page, sales, delivery, restaurant, catalog, inventory (with purchasing), customers, reports
  (with accounting), team, settings. A module names its space with `group` and, inside it, an optional `section`. What is done every
  day comes first, `Setup` last. No route or permission changed.
- Desktop: a rail of spaces and a list of the current one. Phone: a bar at the bottom with the cashier raised in the middle, and a
  sheet with every space. `Ctrl+K` finds any screen, forgiving hamzas and ة/ه.
- Settings show one group at a time, still one form and one save.
- The mark is the letter ن with its dot as the spark, the sister of Wameed's و. Drawings are Phosphor's two-tone icons (MIT), as in the apps.

## Consequences
- A new module picks one of `MenuRegistry::GROUPS`; a new space also needs an entry in `resources/js/ui/spaces.js` (`MenuTest` checks both).
- White text goes on `bg-success`, `bg-danger`, `bg-warning`: as fills they are deeper than the text colours of the same name.

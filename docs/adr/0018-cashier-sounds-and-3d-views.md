# 0018 — Cashier sounds and 3D views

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

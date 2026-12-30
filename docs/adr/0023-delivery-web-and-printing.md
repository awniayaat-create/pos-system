# 0023. The delivery apps in the browser, and printing

## Context
The owner wants the same steps and screens on the web, and printing from the apps and the web: ordinary printers and thermal ones.

## Decision
- **The web is the same Flutter code**, built twice by `tool/web.sh` and served as files at `/wameed/` and `/partners/` of the shop's
  own site. It calls the site it came from, so there is no CORS and no address to type. A second set of pages in Vue would have to be
  kept in step forever.
- A phone shows it whole and can put it on its home screen, which also serves iPhones until there is an Apple account. On a computer
  the app keeps 480 px in the middle: every page measures itself through `MediaQuery`, which the frame narrows.
- The builds are uploaded beside the image (`webapps/`), like the APKs: the small server never builds them.
- **A printout is a picture.** Thermal printers cannot join Arabic letters. `Slip` is a list of steps; one painter draws it at 384 or
  576 dots, or as A4 pages. The picture becomes ESC/POS bands (`GS v 0`), a PDF, or a PNG for the hardware bridge.
- **Ways to a printer**: the system's print window everywhere (ordinary printers, PDF); on phones also a network printer (port 9100)
  and Bluetooth. A web page may not open a network port, and Safari has no Web Bluetooth, so the browser offers the window and the
  bridge the cashier already uses, which prints without a window.
- Only silent ways can print by themselves when an order is accepted.

## Consequences
- The first visit downloads a few megabytes; later ones are answered from the browser's cache.
- A web page rings and shares a driver's place only while it is open: drivers should keep the app.
- iPhones reach only Bluetooth LE printers; Classic ones need Apple's MFi programme.
- Not tried on real printers yet: see `docs/hardware-checklist.ar.md`.

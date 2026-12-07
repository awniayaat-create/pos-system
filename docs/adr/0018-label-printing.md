# 0018 — Label printing

## Context
Shops in Iraq print price and barcode stickers on cheap TSPL label printers (Xprinter XP-365B / XP-370B / XP-420B,
TSC, Gprinter), or on A4 sticker sheets (21, 24, 40 or 65 per sheet) on an office printer. Names are Arabic, which
label printers cannot shape; supermarkets also pack meat and vegetables with weight barcodes, and many shops show
the dollar price next to the dinar price.

## Decision
- `modules/Labels` (requires Catalog). Templates (`label_templates`): a roll (label printer) or an A4 sheet grid,
  sizes in mm, and a design (`Support\LabelDesign`): layout (standard, big price, shelf, tiny, weighed, clothing tag),
  fields on/off, barcode type, text size, frame. Eight ready-made templates are seeded.
- The browser draws every label (`resources/js/layout.js` → `paint.js`), like receipts: barcodes (EAN-13/8, UPC-A,
  Code 128, QR; `symbology.js`) snap to whole printer dots. One picture per distinct label; copies are repeats.
- Three outputs: A4 sheets through the print dialog (start at any sticker of a used sheet), a label printer through
  its driver (one label per page of the label's size), or the hardware bridge `POST /label`, which wraps the picture
  in TSPL (`SIZE`, `GAP`, `BITMAP`, `PRINT n`) for printers with `model = "xprinter-label"`.
- Products come from a scan/search, a category, the products whose price changed since a day
  (`products.price_changed_at`, set by Catalog), a link from the products page (`?products=id:qty`), or another module
  through the `labels.source` hook (Purchasing: a purchase order's received quantities). Currencies adds the dollar
  rate through `labels.bootstrap`.
- Products without a barcode get an in-store EAN-13 (`labels.barcode_prefix`, default 299, + id + check digit) through
  `ProductCatalog::addBarcode`. Weighed products with a scale code (PP+CCCCC) get a scale barcode with the weight or the
  price, as the cashier already reads (`catalog.scale_mode`).

## Consequences
- Labels look the same in the preview, on A4 and on the label printer, in Arabic, Kurdish and English.
- A unit label never carries a carton barcode.
- ZPL (Zebra) printers print through their Windows driver (the print dialog), not through the bridge.

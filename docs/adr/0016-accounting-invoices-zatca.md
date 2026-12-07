# 0016: Accounting on the Iraqi unified chart, customer invoices and quotations, ZATCA QR

## Accounting (`modules/Accounting`)
Double-entry journal (`journal_entries`, `journal_lines`; amounts in minor units, one side per line) and a chart of
accounts installed by the migration from `Support/UnifiedChart`: the main headings of the Iraqi Unified Accounting
System (النظام المحاسبي الموحد: 1 assets, 2 liabilities and equity, 3 expenses, 4 revenues, with 11/13/16/18/21/22/23/26/
31/32/33/36/37/39/41/49 groups) and detailed accounts the accountant may rename, recode or extend. Automatic entries
name accounts by `key` (cash, bank, clearing, receivable, inventory, payables, tax, tips, stored_value, sales,
service, cogs, rounding, supplies, loyalty…), so recoding never breaks posting.

Other modules post through `Accounting\Contracts\Ledger::post()` (balanced or refused, unique per `source` +
`source_id`, so replays are harmless). Listeners:
- `OrderPaid` → Dr each payment's account (by payment type, or the method's `journal_code` when it names an account),
  Cr sales (net of discounts), tax, service charge, tips owed to staff; cash rounding to rounding differences;
  Dr COGS / Cr inventory at the line's cost (perpetual). Refunds are negative and swap sides. A failure is reported,
  never stops a sale.
- `CustomerPaid` (now carries the method) → Dr cash / Cr customers.
- New Purchasing events `SupplierBillRecorded` (goods → inventory, typed bills → commodity supplies) and `SupplierPaid`.

Entries are never edited or deleted: `ReverseEntry` posts the opposite. Statements (`Services/Statements`) are read
straight from the lines: trial balance, income statement for a period, balance sheet at a date with the unclosed
result on the equity side (it must balance; tests check it). Bank reconciliation imports a CSV statement
(date, description, amount[, reference]) and matches each line one to one with a ledger line of the same signed
amount within five days; the rest is matched by hand. Opening balances are a manual entry.
Date columns are written as `Y-m-d` (`DateOnly`) because a date cast stores a time on SQLite and breaks ranges.

## Invoices and quotations (`modules/Invoices`)
`sales_documents` (kind quote | invoice) with lines (qty × price − discount % + tax %). Quotes: draft → sent (numbered
`QUO-`) → accepted/declined → invoiced (makes an invoice draft). Invoices: draft → posted (`INV-` number, goods leave
stock through the new `StockOperations::deliver`, the customer's account is charged through the new
`CustomerStatements::charge`, journal Dr customers / Cr sales and tax, Dr COGS / Cr inventory) → paid in parts
(Dr the method's account / Cr customers). A4 print from the browser. Posted invoices are not edited; a correction is a
manual entry for now (credit notes are a later step).

## ZATCA QR
`App\Core\Zatca\ZatcaQr` and its JS twin `resources/js/zatca.js` build the Saudi simplified-invoice QR (phase 1 TLV:
seller, VAT number, time, total, VAT), checked against ZATCA's published sample. With `receipts.zatca_qr` on, receipts
and posted A4 invoices carry it instead of the order-number QR. Phase 2 (signed XML, clearance with the FATOORA
platform) needs a device certificate from ZATCA and is not built.

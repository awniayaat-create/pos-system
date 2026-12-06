# 0012: Shop sign-up, the user guide and the accountant's Excel

## Sign-up and the vendor's server
Whoever sells Nuqta POS runs one copy with `SUBSCRIPTION_VENDOR=true` and the private key. That copy has a public
`/signup` page (no account needed; throttled, with a hidden honeypot field) that stores `shop_signups`, and an
admin page `/admin/shops` (permission `subscription.vendor`) to follow each shop up and issue its code.
Codes come from `SubscriptionCode::issue()`, the same function as `php artisan subscription:issue`, and a renewal
starts from the end of the paid period. The code goes to the shop by a WhatsApp link (`wa.me`, Iraqi `07…`
numbers turned into `9647…`). Shops' own copies never see these pages: they 404 without `SUBSCRIPTION_VENDOR`.

## User guide
`resources/docs/guide.<locale>.md`, rendered on the server with HTML escaped and shown at `/help` for every user.
Only Arabic is written; other languages show it until their file exists. The guide is plain Markdown so the
shop's own people can edit it without touching code. Videos to record are listed in `docs/videos.ar.md`.

## Tax report and Excel
Paid orders now also fill `report_sales_taxes` (tax by rate per order, a null tax id for untaxed sales so the
rows add up to net sales), from the tax rows already stored on each order line. `reports:rebuild` fills the past.
`App\Core\Export\Xlsx` writes real .xlsx files (zip + XML) with no new Composer package: numbers stay numbers,
sheets are right to left in Arabic and Kurdish. `/admin/reports/accounting.xlsx` gives the accountant one
workbook: summary, months, days, taxes, payments, products (cost and profit only with `reports.profit`).

Found on the way: `Tax::toData()` trimmed zeros from whole amounts ("10" became "1") when the database returns
the rate without decimals (SQLite). Fixed with `Tax::plain()`.

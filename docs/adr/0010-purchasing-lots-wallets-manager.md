# 0010: Purchasing, variants and lots, wallets, manager app

## Purchasing (`modules/Purchasing`)
- Purchase order: draft → sent → received (or cancelled). "Order what is running low" fills the lines from
  `Inventory\Contracts\StockOperations::reorderNeeds()` (the reorder rules, all shelves together).
- Sending marks it sent and opens WhatsApp with the lines (`Messaging\Contracts\MessageSender`, as a wa.me link).
- Receiving goes through `StockOperations::receive()`: Inventory writes and validates a goods receipt, so the
  average cost and the ledger stay Inventory's business. Missing quantities stay off the bill.
- Every received order writes a supplier bill due after `purchasing.payment_days`; bills are paid in parts.
  The "Owed to suppliers" card and the manager app show what is overdue.

## Variants
- A variant is a product of its own (`products.parent_id`, `products.variant`), so its SKU, barcodes, price,
  stock, reports and branch sync work unchanged. The cashier grid hides variants behind their product and
  asks which one; scanning a variant's barcode adds it directly.

## Lots and expiry (Inventory)
- `stock_lots` follows the ledger: `StockLedger::move` takes from the lot that expires first (FEFO) when goods
  leave a shelf, puts the receipt's lot (`lot_code`, `expires_on` on the receipt line) on arrival, and carries
  lots along on transfers. Stock received without a lot is simply not followed by lot.
- "Expiring soon" lists lots within `inventory.expiry_days`; writing one off scraps it.

## Wallets (`modules/Wallets`)
- A transfer payment method names its wallet (Qi Card, ZainCash, FastPay, FIB, ...), may carry the shop's QR
  text and may require the transfer number. The till shows the QR and asks for the number: this works offline.
- With `ZAINCASH_*` set, the till asks the ZainCash merchant gateway (signed JWT `transaction/init`, then
  `transaction/get` until paid; the redirect token is checked with the same secret) and fills the transfer
  number by itself. This is the msisdn + merchant id + secret API; ZainCash's newer OAuth API would be a
  second driver behind the same routes.

## Manager app (`/manager`, `/api/v1/manager`)
- Core page, filled by modules through the `manager.sections` hook (kinds: `compare`, `hours`, `rows`) plus the
  dashboard cards. Reports adds today against yesterday at the same hour, Sessions the open drawers (closing one
  uses the cashier's own close endpoint with `force`), Channels, Inventory and Purchasing their lists.

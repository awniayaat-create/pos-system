# 0007 — Branches sync with a head office server, server to server

## Context
Owners with several shops want one place to see every shop's sales and stock and to manage products and
prices once. Each shop already runs its own server (often the Windows offline edition) and must keep selling
when the internet is down.

## Decision
- Module `BranchSync`. The same app is both sides: a server with branches in **Branches** is a head office;
  a server with an address and token in **Head office sync** is a branch. One server can be both.
- A branch signs its calls with `CODE.secret` (only a SHA-256 of the secret is stored at head office).
  Endpoints live under `/api/v1/hq/*` and are not user tokens.
- **Orders go up.** `OrderPaid` writes a summary of the order (lines by SKU, payments by name) to `branch_outbox`
  in the branch's own database. `branch:sync` (every 5 minutes, and "Sync now") sends 50 at a time. Head office
  keeps each order once per `(branch, order id)`, so a batch sent twice is harmless. Rows are marked sent, never deleted.
- **Stock goes up** as the whole quantity on hand per SKU, replacing the previous picture (`branch_stock`).
- **Catalog comes down** as one snapshot (`Catalog\Contracts\CatalogExchange`): products by SKU, categories and taxes
  by name, never by local ids. Taken only when head office's catalog version changed. A branch can keep its own prices.
- Head office keeps branch sales in its own tables (`branch_orders`, `branch_order_lines`), not in its own orders or
  reports, because they belong to other registers, sessions and cash drawers.

## Consequences
- Products without a SKU stay local. Images are not sent.
- Stock moves between branches (transfers) are not part of this; each shop's ledger stays its own.

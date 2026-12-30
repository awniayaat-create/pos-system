# 0022. Outside sellers, product photos and Google Drive

## Context
Stores and kitchens that do not use the register have to get their menus into the delivery app. Until now the owner typed
everything. The owner also wants photos kept on a free Google Drive account.

## Decision
- **Accepting a join request opens everything**: a user with the role `seller` (or `driver`), a closed store and one category of its
  own. The seller gets an eight-digit code once (five tries, seven days) and picks a password. Their user has no real email:
  `{phone}@phone.invalid`.
- **A seller owns a branch of the catalog**, the store's `root_category_id`. Products stay ordinary products, so the kitchen, the
  register and reports need nothing new. A store can only be handed over when no other store sells from its categories.
- **What customers see changes only on approval.** New items, prices, words, photos and the place wait in `market_changes`, one row
  per item, with a revision so an approval never lets through something typed after it was read. Phone, hours, minimum order, sold
  out and deleting count at once. A store marked trusted skips the wait.
- **Dues are a ledger** (`market_dues`, append-only): each delivered or paid order once (food less commission), payments and
  corrections. An order picked up and paid at the store turns the sum around: the store owes the commission. A store pays for its own
  offer; the management pays for its codes.
- **Photos**: the server makes one small WebP copy and serves it. Drive is an archive, not a photo host: its links are throttled and
  not meant for it. Cloudflare can sit in front by setting one address, when the owner has a domain.
- **Drive** is used with `drive.file` only, so the system sees nothing but its own files. A nightly database copy goes there as an
  AES-256 zip with a password that only the owner knows; the last 14 stay.

## Consequences
- Sellers cannot edit option groups (extras) yet, only sizes.
- Sellers' products show in the shop's own cashier catalog too.
- Dues are not posted to `modules/Accounting`.
- Anyone who loses the backup password loses those copies; the daily copy on the server stays.

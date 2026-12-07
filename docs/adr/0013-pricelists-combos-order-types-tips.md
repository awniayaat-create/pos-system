# 0013: Price lists, order types, combos and tips

## Price lists and order types (`modules/Pricelists`)
A price list holds rules: a product (its variants follow through `parent_id`), a category, or everything, from a
minimum quantity, with a fixed price or a percent off the catalog price (negative adds, for delivery-app prices).
The most specific rule wins, then the highest minimum quantity reached, then the oldest. The engine has twins,
`Support/PricelistEngine.php` and `resources/js/pricelists.js`, checked against `Tests/pricelist-cases.json`.

Which list prices an order: the customer's own list (`pricelist_customer`, e.g. a wholesale trader), else the
order type's, else the default list; the cashier can pick another one. Order types (dine-in, takeaway, delivery)
carry a price list and a **service charge** percent. The service charge is part of the pricing twins
(`price(..., $servicePercent)`, `PricedOrder::$service`): a percent of the lines' totals, untaxed, before cash
rounding. A refund takes the original order's percent, so the service comes back in proportion.

Orders reach these through `Orders\Contracts\OrderPricing` (Pricelists answers; `NoOrderPricing` without it).
`RecordOrder` checks each line against the list's price, so a wholesale price needs no price-override
permission when the order names its list. `pos_orders` keeps `pricelist_id`, `order_type_id`, `order_type`,
`service_percent`, `service_charge`.

## Combos (`modules/Combos`)
A combo is a catalog product (its price is the combo's) with groups; the cashier picks one item per group.
The order records the **items** as lines, so stock, recipes, kitchen tickets and reports work unchanged.
The combo's price is shared by the items' own prices (`combo-prices.js`, largest remainder) and each item's extra
goes to its own line; lines carry `combo {key, product_id, item_id, name}`. The server only checks that the items
make the combo (`Orders\Contracts\ComboMenus`) and that their prices add up to the combo's price (the price
list's, when there is one) plus the extras; anything else is flagged `combo_not_valid` like a price change.

## Tips and splitting
A tip (`pos_orders.tip`) is paid with the order on top of its total: payments cover total + tip and change is
worked out after it. It is not a sale (report `tip` column, apart from `total`). Percent tips round to the cash
step. "Keep the change" turns the change into the tip. Splitting a bill by items stays the restaurant's split;
the payment screen adds "split between N", which fills each payment with an equal share.

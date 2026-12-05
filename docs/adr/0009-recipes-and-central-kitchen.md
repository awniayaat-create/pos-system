# 0009 — Recipes, central kitchen and order throttling

## Decision
- **Recipes module.** `recipes` + `recipe_lines` (quantity in the ingredient's own unit, waste %, recipe yield).
  It answers `Inventory\Contracts\StockComponents`: when a dish with a recipe is sold, Inventory moves its
  ingredients instead of the dish. A component with its own recipe that keeps no stock (a sauce made on the spot)
  is opened up in turn; one that keeps stock (dough from the central kitchen) is taken as it is.
- A dish's **cost** (used by profit reports through `unit_cost`) is the sum of its ingredients' costs. Inventory fires
  `StockCostsChanged` when a receipt or a batch changes an average cost, and Recipes updates every dish made of it.
- **Central kitchen**: `Inventory\Contracts\StockOperations::produce()` moves the components to a `production`
  location and the batch to the shelf at their cost (AVCO). Batches go to branches with the existing transfers.
  Waste is moved to `scrap` with a reason; both are listed in `kitchen_batches` for the 30-day totals.
- **Throttling** (Channels): a channel may take at most `max_orders` per slot (`channels.slot_minutes`), all apps
  together at most `channels.kitchen_max`; the cashier can pause an app for 15/30/60 minutes. Refused orders get
  429 `busy` or 503 `paused` with `retry_after`; the menu feed says `accepting`. Phone orders are never refused.

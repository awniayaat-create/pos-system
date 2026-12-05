<?php

namespace Modules\Inventory\Contracts;

/** Stock changes other modules make: producing in a kitchen and throwing away (waste). */
interface StockOperations
{
    /** @return list<array{id: int, name: string}> shelves (internal locations) */
    public function shelves(): array;

    /**
     * Makes $quantity of a product from its components, on one shelf: the components
     * leave, the product arrives at their cost (its average cost follows).
     *
     * @param  list<array{product_id: int, quantity: string}>  $components  in total, for the whole quantity
     * @return array{cost: int, unit_cost: int} cost of the whole batch and of one unit
     */
    public function produce(int $productId, string $quantity, array $components, ?int $shelfId, array $reference): array;

    /** Throws stock away (spoiled, burnt, dropped). @return int the value lost */
    public function scrap(int $productId, string $quantity, ?int $shelfId, string $reason, array $reference = []): int;
}

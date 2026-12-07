<?php

namespace Modules\Inventory\Contracts;

/** Stock changes other modules make: producing in a kitchen, throwing away (waste), receiving bought goods. */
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

    /** @return list<array{id: int, name: string, phone: ?string}> active suppliers */
    public function suppliers(): array;

    /** @return list<array{product_id: int, on_hand: string, to_order: string}> products at or below their reorder level, all shelves together */
    public function reorderNeeds(): array;

    /**
     * Receives bought goods onto a shelf through a validated goods receipt (average cost follows).
     *
     * @param  list<array{product_id: int, quantity: string, unit_cost: int, lot_code?: ?string, expires_on?: ?string}>  $lines
     * @return string the receipt's number
     */
    public function receive(array $lines, ?int $shelfId, ?int $supplierId, string $reference, int $userId): string;

    /**
     * Goods leaving to a customer outside the till (an invoice), or back (a credit note: negative quantity).
     * Products that do not track stock are skipped. Returns the cost of what left, in minor units.
     *
     * @param  list<array{product_id: int, quantity: string}>  $lines
     * @param  array{type: string, id: int, reference: string}  $reference
     */
    public function deliver(array $lines, ?int $shelfId, array $reference, int $userId): int;
}

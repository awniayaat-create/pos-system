<?php

namespace Modules\Orders\Contracts;

/**
 * Sends an order that is not a table's bill (delivery, call center) to the
 * kitchen. The Restaurant module answers with its stations and display;
 * without it nothing is sent.
 */
interface KitchenQueue
{
    /**
     * @param  list<array{product_id: int, name: string, quantity: string|float, options?: list<string>, note?: string}>  $items
     * @return list<array> the kitchen tickets made, to print at the stations
     */
    public function send(string $label, array $items, string $reference, ?string $by = null): array;
}

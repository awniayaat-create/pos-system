<?php

namespace Modules\Inventory\Contracts;

/**
 * What one unit of a product takes from stock when it is sold, when that is
 * not the product itself (a burger takes bread, meat and sauce). The Recipes
 * module answers; without it every product is its own component.
 */
interface StockComponents
{
    /** @return list<array{product_id: int, quantity: string}>|null per one unit sold; null = the product itself */
    public function componentsFor(int $productId): ?array;
}

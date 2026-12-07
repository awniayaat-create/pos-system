<?php

namespace Modules\Orders\Contracts;

use Carbon\CarbonImmutable;
use Modules\Catalog\Data\ProductData;

/**
 * Price lists (wholesale, delivery prices…) and order types (dine-in,
 * takeaway, delivery) with their service charge. The Pricelists module answers.
 */
interface OrderPricing
{
    /** The unit price a price list gives the product at that quantity; null when the list has no rule for it. */
    public function unitPrice(int $pricelistId, ProductData $product, string $quantity, CarbonImmutable $at): ?int;

    public function pricelistExists(int $pricelistId): bool;

    /** @return array{id: int, name: string, service_percent: string, pricelist_id: ?int}|null */
    public function orderType(int $orderTypeId): ?array;
}

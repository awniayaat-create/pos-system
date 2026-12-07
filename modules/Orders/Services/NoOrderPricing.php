<?php

namespace Modules\Orders\Services;

use Carbon\CarbonImmutable;
use Modules\Catalog\Data\ProductData;
use Modules\Orders\Contracts\OrderPricing;

/** Without the Pricelists module every product sells at its catalog price and there are no order types. */
class NoOrderPricing implements OrderPricing
{
    public function unitPrice(int $pricelistId, ProductData $product, string $quantity, CarbonImmutable $at): ?int
    {
        return null;
    }

    public function pricelistExists(int $pricelistId): bool
    {
        return false;
    }

    public function orderType(int $orderTypeId): ?array
    {
        return null;
    }
}

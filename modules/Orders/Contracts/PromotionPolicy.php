<?php

namespace Modules\Orders\Contracts;

use Carbon\CarbonImmutable;
use Modules\Catalog\Data\ProductData;

/**
 * Which discount a promotion gives a line. The Promotions module binds the
 * real one; without it no promotion exists and every discount needs a permission.
 */
interface PromotionPolicy
{
    /** @return array{percent: string, amount: int}|null null when the promotion does not apply */
    public function discountFor(int $promotionId, ProductData $product, string $quantity, int $unitPrice, CarbonImmutable $at): ?array;
}

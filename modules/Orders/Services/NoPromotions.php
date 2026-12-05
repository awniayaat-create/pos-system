<?php

namespace Modules\Orders\Services;

use Carbon\CarbonImmutable;
use Modules\Catalog\Data\ProductData;
use Modules\Orders\Contracts\PromotionPolicy;

class NoPromotions implements PromotionPolicy
{
    public function discountFor(int $promotionId, ProductData $product, string $quantity, int $unitPrice, CarbonImmutable $at): ?array
    {
        return null;
    }
}

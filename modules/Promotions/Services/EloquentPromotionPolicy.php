<?php

namespace Modules\Promotions\Services;

use Carbon\CarbonImmutable;
use Modules\Catalog\Data\ProductData;
use Modules\Orders\Contracts\PromotionPolicy;
use Modules\Promotions\Models\Promotion;
use Modules\Promotions\Support\PromotionEngine;

/** Checks the promotion a cashier screen applied, at the time the order was made. */
class EloquentPromotionPolicy implements PromotionPolicy
{
    public function discountFor(int $promotionId, ProductData $product, string $quantity, int $unitPrice, CarbonImmutable $at): ?array
    {
        $promotion = Promotion::find($promotionId);
        if (! $promotion) {
            return null;
        }

        return PromotionEngine::discountFor(
            $promotion->toEngine(),
            ['id' => $product->id, 'category_id' => $product->categoryId],
            $quantity,
            $unitPrice,
            PromotionEngine::localTime($at, (string) config('pos.timezone')),
        );
    }
}

<?php

namespace Modules\Pricelists\Services;

use Carbon\CarbonImmutable;
use Modules\Catalog\Data\ProductData;
use Modules\Orders\Contracts\OrderPricing;
use Modules\Pricelists\Models\OrderType;
use Modules\Pricelists\Models\Pricelist;
use Modules\Pricelists\Support\PricelistEngine;

class EloquentOrderPricing implements OrderPricing
{
    /** @var array<int, ?array> rules per list, for one request */
    private array $items = [];

    public function unitPrice(int $pricelistId, ProductData $product, string $quantity, CarbonImmutable $at): ?int
    {
        $items = $this->items[$pricelistId] ??= Pricelist::with('items')->find($pricelistId)?->items->map->toEngine()->all();
        if ($items === null) {
            return null;
        }

        return PricelistEngine::priceFor($items, ['id' => $product->id, 'parent_id' => $product->parentId, 'category_id' => $product->categoryId, 'price' => $product->price], $quantity);
    }

    public function pricelistExists(int $pricelistId): bool
    {
        return Pricelist::whereKey($pricelistId)->exists();
    }

    public function orderType(int $orderTypeId): ?array
    {
        $type = OrderType::find($orderTypeId);

        return $type ? ['id' => $type->id, 'name' => $type->name, 'service_percent' => (string) (float) $type->service_percent, 'pricelist_id' => $type->pricelist_id] : null;
    }
}

<?php

namespace Modules\Combos\Services;

use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Combos\Models\ComboGroup;
use Modules\Orders\Contracts\ComboMenus;

class EloquentComboMenus implements ComboMenus
{
    public function __construct(private ProductCatalog $catalog) {}

    public function resolve(int $comboProductId, array $itemIds): ?array
    {
        $groups = ComboGroup::with('items')->where('product_id', $comboProductId)->get();
        if ($groups->isEmpty() || count($itemIds) !== $groups->count()) {
            return null;
        }

        $products = [];
        $extra = 0;
        foreach ($groups as $group) {
            $picked = $group->items->whereIn('id', $itemIds);
            if ($picked->count() !== 1) {
                return null; // every group exactly once
            }
            $item = $picked->first();
            $products[$item->id] = $item->product_id;
            $extra += $item->extra_price;
        }

        return ['name' => $this->catalog->find($comboProductId)?->name ?? '', 'extra' => $extra, 'products' => $products];
    }
}

<?php

namespace Modules\Recipes\Services;

use App\Core\Money\Money;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Contracts\StockOperations;
use Modules\Recipes\Models\KitchenBatch;

/**
 * The central kitchen: makes batches (sauces, dough, marinated meat) from their
 * recipes, so they arrive on the shelf at their real cost and go to branches by
 * transfer; and records what is thrown away.
 */
class Kitchen
{
    public function __construct(private RecipeBook $recipes, private StockOperations $stock, private ProductCatalog $catalog) {}

    public function produce(int $productId, string $quantity, ?int $shelfId, int $userId): KitchenBatch
    {
        $product = $this->catalog->find($productId);
        $parts = $this->recipes->componentsFor($productId);
        if (! $product || $parts === null) {
            throw ValidationException::withMessages(['product_id' => __('This product has no recipe.')]);
        }
        if (! $product->tracksStock()) {
            throw ValidationException::withMessages(['product_id' => __('Only products that keep stock can be made ahead.')]);
        }
        $qty = Money::fromMajor($quantity, 3);
        $components = array_map(fn ($p) => [
            'product_id' => $p['product_id'],
            'quantity' => Money::toMajor(Money::divRound(Money::fromMajor($p['quantity'], 4) * $qty, 10000), 3),
        ], $parts);
        $components = array_values(array_filter($components, fn ($c) => Money::fromMajor($c['quantity'], 3) > 0));

        $batch = KitchenBatch::create(['kind' => 'production', 'product_id' => $productId, 'quantity' => $quantity, 'cost' => 0, 'location_id' => $shelfId, 'user_id' => $userId]);
        $result = $this->stock->produce($productId, $quantity, $components, $shelfId, ['type' => 'production', 'id' => $batch->id, 'reference' => 'MO-'.$batch->id, 'user_id' => $userId]);
        $batch->update(['cost' => $result['cost']]);
        $this->recipes->refresh([$productId]);

        return $batch;
    }

    public function waste(int $productId, string $quantity, ?int $shelfId, string $reason, int $userId): KitchenBatch
    {
        $product = $this->catalog->find($productId) ?? throw ValidationException::withMessages(['product_id' => __('Unknown product.')]);
        $parts = $product->tracksStock() ? null : $this->recipes->componentsFor($productId);
        if (! $product->tracksStock() && $parts === null) {
            throw ValidationException::withMessages(['product_id' => __(':name does not keep stock.', ['name' => $product->name])]);
        }
        $batch = KitchenBatch::create(['kind' => 'waste', 'product_id' => $productId, 'quantity' => $quantity, 'cost' => 0, 'location_id' => $shelfId, 'reason' => $reason, 'user_id' => $userId]);
        $ref = ['type' => 'waste', 'id' => $batch->id, 'reference' => 'W-'.$batch->id, 'user_id' => $userId];
        $lost = 0;
        if ($parts === null) {
            $lost = $this->stock->scrap($productId, $quantity, $shelfId, $reason, $ref);
        } else {
            // A finished dish thrown away: its ingredients are gone.
            $qty = Money::fromMajor($quantity, 3);
            foreach ($parts as $p) {
                $milli = Money::divRound(Money::fromMajor($p['quantity'], 4) * $qty, 10000);
                if ($milli > 0 && $this->catalog->find($p['product_id'])?->tracksStock()) {
                    $lost += $this->stock->scrap($p['product_id'], Money::toMajor($milli, 3), $shelfId, $reason.' ('.$product->name.')', $ref);
                }
            }
        }
        $batch->update(['cost' => $lost]);

        return $batch;
    }
}

<?php

namespace Modules\StoreMap\Services;

use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Contracts\StockLevels;
use Modules\StoreMap\Models\Area;
use Modules\StoreMap\Models\Fixture;
use Modules\StoreMap\Models\Slot;

/**
 * What the 3D store map shows: every area with its fixtures and slots, and
 * the products on them with what is on hand, so shelves that need filling
 * can be marked.
 */
class StoreMapData
{
    public function __construct(private ProductCatalog $catalog, private StockLevels $stock) {}

    /** @return array{areas: list<array>, products: array<int, array>} */
    public function all(): array
    {
        $areas = Area::with('fixtures.slots')->orderBy('sort')->orderBy('id')->get();
        $productIds = $areas->flatMap(fn (Area $a) => $a->fixtures->flatMap(fn (Fixture $f) => $f->slots->pluck('product_id')))->unique()->values()->all();
        $products = $this->products($productIds);

        return [
            'areas' => $areas->map(fn (Area $a) => [
                'id' => $a->id, 'name' => $a->name, 'cols' => $a->cols, 'rows' => $a->rows,
                'fixtures' => $a->fixtures->map(fn (Fixture $f) => [
                    'id' => $f->id, 'code' => $f->code, 'kind' => $f->kind, 'x' => $f->x, 'y' => $f->y, 'w' => $f->w, 'h' => $f->h,
                    'rotation' => $f->rotation, 'levels' => $f->levels, 'bays' => $f->bays, 'bay_count' => $f->bayCount(),
                    'slots' => $f->slots->filter(fn (Slot $s) => isset($products[$s->product_id]))->map(fn (Slot $s) => [
                        'id' => $s->id, 'product_id' => $s->product_id, 'level' => $s->level, 'position' => $s->position,
                        'min_quantity' => $s->min_quantity === null ? null : (float) $s->min_quantity,
                        'low' => $this->low($products[$s->product_id], $s),
                    ])->values()->all(),
                ])->all(),
            ])->all(),
            'products' => $products,
        ];
    }

    /** @return array<int, array> products by id, with on hand quantity */
    public function products(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $onHand = $this->stock->onHand();
        $out = [];
        foreach ($this->catalog->findMany($ids) as $id => $p) {
            $out[$id] = [
                'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'category_id' => $p->categoryId,
                'color' => $p->color, 'image_url' => $p->imageUrl, 'uom' => $p->uom,
                'tracks_stock' => $p->tracksStock(),
                'on_hand' => $p->tracksStock() ? (float) ($onHand[$p->id] ?? 0) : null,
                'barcodes' => array_column($p->barcodes, 'barcode'),
            ];
        }

        return $out;
    }

    /** A slot needs filling: under its minimum, or empty when it has none. */
    private function low(array $product, Slot $slot): bool
    {
        if (! $product['tracks_stock']) {
            return false;
        }

        return $slot->min_quantity !== null ? $product['on_hand'] <= (float) $slot->min_quantity : $product['on_hand'] <= 0;
    }
}

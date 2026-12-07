<?php

namespace Modules\Labels\Support;

use App\Models\Setting;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Catalog\Data\ProductData;

/** Products as the label page needs them. */
final class LabelItems
{
    public function __construct(private ProductCatalog $catalog) {}

    public function row(ProductData $p, array $categories = []): array
    {
        $prefixes = array_filter(array_map('trim', explode(',', (string) Setting::get('catalog.scale_prefixes', ''))));
        $scale = null;
        $barcode = null;
        foreach ($p->barcodes as $b) {
            $isScale = strlen($b['barcode']) === 7 && ctype_digit($b['barcode']) && in_array(substr($b['barcode'], 0, 2), $prefixes, true);
            if ($isScale) {
                $scale ??= $b['barcode'];
            } elseif ((float) $b['quantity'] === 1.0) {
                $barcode ??= $b['barcode'];
            }
        }

        return [
            'id' => $p->id,
            'name' => $p->name,
            'name_alt' => $p->nameAlt,
            'variant' => $p->variant,
            'sku' => $p->sku,
            'price' => $p->price,
            'uom' => $p->uom,
            'weighable' => $p->weighable,
            // A carton barcode would sell the whole carton: a unit label never carries it.
            'barcode' => $barcode,
            'scale_code' => $scale,
            'category' => $categories[$p->categoryId] ?? null,
            'type' => $p->type,
        ];
    }

    /**
     * @param  array<int, int|float|string>  $quantities  product id => labels
     * @return list<array{product: array, quantity: int}>
     */
    public function forQuantities(array $quantities): array
    {
        $categories = $this->catalog->categoryNames();
        $products = $this->catalog->findMany(array_map('intval', array_keys($quantities)));
        $items = [];
        foreach ($quantities as $id => $qty) {
            if (($p = $products[(int) $id] ?? null) && $p->type !== 'service') {
                $items[] = ['product' => $this->row($p, $categories), 'quantity' => max(1, min(999, (int) ceil((float) $qty)))];
            }
        }

        return $items;
    }
}

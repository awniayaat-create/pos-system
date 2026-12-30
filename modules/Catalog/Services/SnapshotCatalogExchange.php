<?php

namespace Modules\Catalog\Services;

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\CatalogExchange;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductBarcode;
use Modules\Catalog\Models\Tax;

class SnapshotCatalogExchange implements CatalogExchange
{
    public function __construct(private ProductCatalog $catalog, private ProductWriter $writer) {}

    public function export(): array
    {
        $categories = Category::orderBy('id')->get();
        $names = $categories->pluck('name', 'id');

        return [
            'version' => $this->catalog->version(),
            'categories' => $categories->map(fn (Category $c) => [
                'name' => $c->name, 'name_alt' => $c->name_alt, 'color' => $c->color, 'sort' => (int) $c->sort,
                'pos_visible' => (bool) $c->pos_visible, 'parent' => $c->parent_id ? $names[$c->parent_id] ?? null : null,
            ])->values()->all(),
            'taxes' => Tax::orderBy('id')->get()->map(fn (Tax $t) => [
                'name' => $t->name, 'type' => $t->type, 'amount' => (string) $t->amount, 'price_include' => (bool) $t->price_include,
                'sequence' => (int) $t->sequence, 'is_active' => (bool) $t->is_active,
            ])->values()->all(),
            'products' => Product::withTrashed()->with(['taxes', 'barcodes'])->whereNotNull('sku')->where('sku', '!=', '')->orderBy('id')->get()
                ->map(fn (Product $p) => [
                    'sku' => $p->sku, 'name' => $p->name, 'name_alt' => $p->name_alt,
                    'category' => $p->category_id ? $names[$p->category_id] ?? null : null,
                    'type' => $p->type, 'uom' => $p->uom, 'price' => $p->price, 'color' => $p->color,
                    'is_active' => $p->is_active && ! $p->trashed(), 'pos_visible' => $p->pos_visible,
                    'weighable' => $p->weighable, 'sort' => (int) $p->sort,
                    'taxes' => $p->taxes->pluck('name')->values()->all(),
                    'barcodes' => $p->barcodes->map(fn ($b) => ['barcode' => $b->barcode, 'quantity' => (string) $b->quantity])->values()->all(),
                ])->values()->all(),
        ];
    }

    public function import(array $snapshot, bool $prices = true): array
    {
        return DB::transaction(function () use ($snapshot, $prices) {
            $result = ['categories' => 0, 'taxes' => 0, 'created' => 0, 'updated' => 0];

            $categoryIds = [];
            foreach ($snapshot['categories'] ?? [] as $row) {
                $category = Category::firstOrNew(['name' => $row['name']]);
                $category->fill(array_intersect_key($row, array_flip(['name_alt', 'color', 'sort', 'pos_visible'])));
                if ($category->isDirty()) {
                    $category->save();
                    $result['categories']++;
                }
                $categoryIds[$row['name']] = $category->id;
            }
            foreach ($snapshot['categories'] ?? [] as $row) {
                $parent = ($row['parent'] ?? null) ? ($categoryIds[$row['parent']] ?? null) : null;
                $category = Category::find($categoryIds[$row['name']]);
                if ($category->parent_id !== $parent) {
                    $category->update(['parent_id' => $parent]);
                }
            }

            $taxIds = [];
            foreach ($snapshot['taxes'] ?? [] as $row) {
                $tax = Tax::firstOrNew(['name' => $row['name']]);
                $fields = array_intersect_key($row, array_flip(['type', 'amount', 'price_include', 'sequence', 'is_active']));
                if ($tax->exists && (float) $tax->amount === (float) $row['amount']) {
                    unset($fields['amount']); // "15" and "15.0000" are the same rate
                }
                $tax->fill($fields);
                if ($tax->isDirty()) {
                    $tax->save();
                    $result['taxes']++;
                }
                $taxIds[$row['name']] = $tax->id;
            }

            foreach ($snapshot['products'] ?? [] as $row) {
                if (blank($row['sku'] ?? null)) {
                    continue;
                }
                $product = Product::withTrashed()->where('sku', $row['sku'])->first();
                $attributes = [
                    'sku' => $row['sku'], 'name' => $row['name'], 'name_alt' => $row['name_alt'] ?? null,
                    'category_id' => $row['category'] ? ($categoryIds[$row['category']] ?? null) : null,
                    'type' => $row['type'], 'uom' => $row['uom'], 'color' => $row['color'] ?? null,
                    'is_active' => (bool) $row['is_active'], 'pos_visible' => (bool) $row['pos_visible'],
                    'weighable' => (bool) ($row['weighable'] ?? false), 'sort' => (int) ($row['sort'] ?? 0),
                ];
                if ($prices || ! $product) {
                    $attributes['price'] = (int) $row['price'];
                }
                if (array_key_exists('image_path', $row)) {
                    $attributes['image_path'] = $row['image_path']; // a file already on the public disk (demo photos)
                }
                $taxes = array_values(array_filter(array_map(fn ($name) => $taxIds[$name] ?? null, $row['taxes'] ?? [])));
                $barcodes = $row['barcodes'] ?? [];

                if ($product && ! $this->changed($product, $attributes, $taxes, $barcodes)) {
                    continue;
                }
                if ($product?->trashed()) {
                    $product->restore();
                }
                // A barcode moved to this product at head office: take it from the local product that had it.
                ProductBarcode::whereIn('barcode', array_column($barcodes, 'barcode'))
                    ->when($product, fn ($q) => $q->where('product_id', '!=', $product->id))->delete();

                $result[$product ? 'updated' : 'created']++;
                $this->writer->save($product, $attributes, $taxes, $barcodes);
            }

            return $result;
        });
    }

    private function changed(Product $product, array $attributes, array $taxes, array $barcodes): bool
    {
        if ($product->trashed()) {
            return true;
        }
        foreach ($attributes as $key => $value) {
            if ($product->{$key} != $value) {
                return true;
            }
        }
        $have = $product->taxes()->pluck('taxes.id')->sort()->values()->all();
        $want = collect($taxes)->sort()->values()->all();
        if ($have != $want) {
            return true;
        }
        $haveCodes = $product->barcodes()->get()->mapWithKeys(fn ($b) => [$b->barcode => (float) $b->quantity])->sortKeys()->all();
        $wantCodes = collect($barcodes)->mapWithKeys(fn ($b) => [$b['barcode'] => (float) ($b['quantity'] ?? 1)])->sortKeys()->all();

        return $haveCodes != $wantCodes;
    }
}

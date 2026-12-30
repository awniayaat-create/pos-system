<?php

namespace Modules\Catalog\Services;

use App\Core\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Contracts\ProductEditor;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\Product;

class EloquentProductEditor implements ProductEditor
{
    public function __construct(private ProductWriter $writer) {}

    public function saveCategory(?int $id, string $name, ?int $parentId = null): int
    {
        if ($id !== null) {
            Category::findOrFail($id)->update(['name' => $name]);

            return $id;
        }

        return Category::create(['name' => $name, 'parent_id' => $parentId, 'pos_visible' => true, 'sort' => (int) Category::max('sort') + 1])->id;
    }

    public function saveProduct(?int $id, array $data): int
    {
        return DB::transaction(function () use ($id, $data) {
            $product = $id === null ? null : Product::with('taxes:id', 'barcodes', 'variants')->whereNull('parent_id')->findOrFail($id);
            $sizes = $data['sizes'] ?? [];
            $old = $product?->image_path;
            $changes = ['name' => $data['name'], 'category_id' => $data['category_id'], 'price' => $sizes ? min(array_column($sizes, 'price')) : $data['price']];
            if (array_key_exists('image_path', $data)) {
                $changes['image_path'] = $data['image_path'];
            }
            // Sold as it is made: a seller outside the shop has no stock here.
            $changes += $product ? [] : ['type' => 'consumable', 'uom' => 'unit', 'is_active' => true, 'pos_visible' => true, 'sort' => (int) Product::where('category_id', $data['category_id'])->max('sort') + 1];
            $product = $this->writer->save($product, $changes, $product?->taxes->pluck('id')->all() ?? [], $product?->barcodes->map->only(['barcode', 'quantity'])->all() ?? []);
            // Only a photo of its own: bundled ones are shared.
            if ($old && $old !== $product->image_path && str_starts_with($old, 'products/')) {
                Storage::disk('public')->delete($old);
            }

            $had = $product->variants()->get()->keyBy('variant');
            foreach ($sizes as $i => $size) {
                $row = $had->pull($size['name']);
                $this->writer->save($row, [
                    'parent_id' => $product->id, 'variant' => $size['name'], 'name' => $product->name.' - '.$size['name'], 'price' => $size['price'], 'sort' => $i,
                    'category_id' => $product->category_id,
                ] + ($row ? [] : ['type' => $product->type, 'uom' => 'unit', 'is_active' => true, 'pos_visible' => true]), $product->taxes()->pluck('taxes.id')->all(), $row?->barcodes->map->only(['barcode', 'quantity'])->all() ?? []);
            }
            $had->each->delete();

            return $product->id;
        });
    }

    public function deleteProduct(int $id): void
    {
        DB::transaction(function () use ($id) {
            $product = Product::whereNull('parent_id')->findOrFail($id);
            $product->variants()->get()->each->delete();
            $product->delete();
            Audit::log('product.deleted', $product, ['name' => $product->name]);
        });
    }
}

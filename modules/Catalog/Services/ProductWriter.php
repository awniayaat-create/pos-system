<?php

namespace Modules\Catalog\Services;

use App\Core\Audit\Audit;
use App\Core\Photos\PhotoStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Models\Product;

/** Creates and updates products with their taxes, barcodes and image. */
class ProductWriter
{
    public function __construct(private PhotoStore $photos) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $taxIds
     * @param  list<array{barcode: string, quantity?: string|null}>  $barcodes
     */
    public function save(?Product $product, array $attributes, array $taxIds, array $barcodes, ?UploadedFile $image = null, bool $removeImage = false): Product
    {
        return DB::transaction(function () use ($product, $attributes, $taxIds, $barcodes, $image, $removeImage) {
            $oldPrice = $product?->price;
            $product ??= new Product;
            $product->fill($attributes);

            if (($removeImage || $image) && $product->image_path) {
                Storage::disk('public')->delete($product->image_path);
                $product->image_path = null;
            }
            if ($image) {
                $product->image_path = $this->photos->put($image, 'products', $product->name);
            }
            $product->save();

            $product->taxes()->sync($taxIds);
            $product->barcodes()->whereNotIn('barcode', array_column($barcodes, 'barcode'))->delete();
            foreach ($barcodes as $row) {
                $product->barcodes()->updateOrCreate(['barcode' => trim($row['barcode'])], ['quantity' => $row['quantity'] ?? 1]);
            }

            // Taxes and barcodes live in other tables: touch the product so cashier screens pick it up.
            $product->touch();

            if ($oldPrice !== null && $oldPrice !== $product->price) {
                Audit::log('product.price_changed', $product, ['from' => $oldPrice, 'to' => $product->price]);
            }

            return $product;
        });
    }
}

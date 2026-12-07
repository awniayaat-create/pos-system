<?php

namespace Modules\Catalog\Services;

use App\Core\Audit\Audit;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Catalog\Data\ProductData;
use Modules\Catalog\Events\ProductAvailabilityChanged;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductBarcode;
use Modules\Catalog\Models\Tax;
use Modules\Catalog\Support\ScaleBarcode;

class EloquentProductCatalog implements ProductCatalog
{
    public function find(int $id): ?ProductData
    {
        return Product::withTrashed()->with(['taxes', 'barcodes'])->find($id)?->toData();
    }

    public function findMany(array $ids): array
    {
        return Product::withTrashed()->with(['taxes', 'barcodes'])->whereIn('id', array_unique($ids))->get()
            ->mapWithKeys(fn (Product $p) => [$p->id => $p->toData()])
            ->all();
    }

    public function posCatalog(): array
    {
        return [
            'products' => Product::sellable()->with(['taxes', 'barcodes'])->orderBy('sort')->orderBy('name')->get()
                ->map(fn (Product $p) => $p->toData()->toArray())->all(),
            'categories' => Category::where('pos_visible', true)->orderBy('sort')->orderBy('name')
                ->get(['id', 'parent_id', 'name', 'name_alt', 'color'])->toArray(),
            'taxes' => Tax::where('is_active', true)->orderBy('sequence')->get()->map(fn (Tax $t) => $t->toData()->toArray())->all(),
            'scale' => [
                'prefixes' => $this->scalePrefixes(),
                'mode' => Setting::get('catalog.scale_mode', 'weight'),
            ],
            'version' => $this->version(),
        ];
    }

    public function version(): int
    {
        $latest = array_filter([
            Product::withTrashed()->max('updated_at'),
            Product::onlyTrashed()->max('deleted_at'),
            Category::max('updated_at'),
            Tax::max('updated_at'),
        ]);

        return $latest ? max(array_map(fn ($t) => Carbon::parse($t)->getTimestamp(), $latest)) : 0;
    }

    public function changesSince(int $version): array
    {
        $since = Carbon::createFromTimestamp($version);
        $taxesChanged = Tax::where('updated_at', '>=', $since)->exists();
        $categoriesChanged = Category::where('updated_at', '>=', $since)->exists();

        if ($taxesChanged || $version === 0) {
            // A tax change touches the price of many products: send everything.
            $catalog = $this->posCatalog();

            return ['version' => $catalog['version'], 'full' => true, 'products' => $catalog['products'], 'removed' => [],
                'categories' => $catalog['categories'], 'taxes' => $catalog['taxes']];
        }

        $changed = Product::withTrashed()->with(['taxes', 'barcodes'])
            ->where(fn ($q) => $q->where('updated_at', '>=', $since)->orWhere('deleted_at', '>=', $since))
            ->get();
        [$sellable, $gone] = $changed->partition(fn (Product $p) => ! $p->trashed() && $p->is_active && $p->pos_visible);

        return [
            'version' => $this->version(),
            'full' => false,
            'products' => $sellable->map(fn (Product $p) => $p->toData()->toArray())->values()->all(),
            'removed' => $gone->pluck('id')->values()->all(),
            'categories' => $categoriesChanged ? $this->posCatalog()['categories'] : null,
            'taxes' => null,
        ];
    }

    public function paginate(?string $search = null, ?int $categoryId = null, int $perPage = 30, bool $stockableOnly = false)
    {
        return Product::query()
            ->with(['taxes', 'barcodes'])
            ->where('is_active', true)
            ->when($stockableOnly, fn ($q) => $q->where('type', 'stockable'))
            ->when($search, fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")
                ->orWhere('name_alt', 'like', "%{$term}%")
                ->orWhere('sku', $term)
                ->orWhereHas('barcodes', fn ($b) => $b->where('barcode', $term))))
            ->when($categoryId, fn ($q, $c) => $q->where('category_id', $c))
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (Product $p) => $p->toData());
    }

    public function setPrice(int $productId, int $price, string $reason): void
    {
        $product = Product::find($productId);
        if (! $product || $product->price === $price) {
            return;
        }
        $old = $product->price;
        $product->update(['price' => max(0, $price)]); // updated_at moves: cashier screens take the new price
        Audit::log('product.price_changed', $product, ['from' => $old, 'to' => $product->price, 'reason' => $reason]);
    }

    public function findBySkus(array $skus): array
    {
        if (! $skus) {
            return [];
        }

        return Product::with(['taxes', 'barcodes'])->where('is_active', true)->whereIn('sku', array_values(array_unique($skus)))->get()
            ->mapWithKeys(fn (Product $p) => [$p->sku => $p->toData()])
            ->all();
    }

    public function setAvailable(int $productId, bool $available, ?int $userId = null): void
    {
        $product = Product::find($productId);
        if (! $product || $product->available === $available) {
            return;
        }
        $product->update(['available' => $available]); // updated_at moves: cashier screens hear of it
        Audit::log($available ? 'product.back_in' : 'product.sold_out', $product, [], $userId);
        ProductAvailabilityChanged::dispatch($product->id, $available);
    }

    public function setCost(int $productId, int $cost): void
    {
        // Cost is not on the cashier screen: keep updated_at so devices are not asked to reload.
        Product::withTrashed()->whereKey($productId)->toBase()->update(['cost' => max(0, $cost)]);
    }

    public function lookupBarcode(string $barcode): ?array
    {
        $barcode = trim($barcode);
        $row = ProductBarcode::with('product.taxes', 'product.barcodes')->where('barcode', $barcode)->first();
        if ($row?->product?->is_active) {
            return ['product' => $row->product->toData(), 'quantity' => (string) $row->quantity, 'price' => null];
        }

        $scale = ScaleBarcode::parse($barcode, $this->scalePrefixes());
        if ($scale && ($row = ProductBarcode::with('product.taxes', 'product.barcodes')->where('barcode', $scale['code'])->first())?->product?->is_active) {
            return Setting::get('catalog.scale_mode', 'weight') === 'price'
                ? ['product' => $row->product->toData(), 'quantity' => '1', 'price' => $scale['value']]
                : ['product' => $row->product->toData(), 'quantity' => number_format($scale['value'] / 1000, 3, '.', ''), 'price' => null];
        }

        return null;
    }

    /** @return list<string> */
    private function scalePrefixes(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) Setting::get('catalog.scale_prefixes', '')))));
    }

    public function categoryNames(): array
    {
        return Category::orderBy('name')->pluck('name', 'id')->all();
    }

    public function priceChangedSince(\DateTimeInterface $since): array
    {
        return Product::with(['taxes', 'barcodes'])->where('is_active', true)
            ->where('price_changed_at', '>=', $since)
            ->orderBy('category_id')->orderBy('name')->limit(2000)->get()
            ->map(fn (Product $p) => $p->toData())->all();
    }

    public function addBarcode(int $productId, string $barcode): bool
    {
        $barcode = trim($barcode);
        if ($barcode === '' || ProductBarcode::where('barcode', $barcode)->exists() || ! Product::whereKey($productId)->exists()) {
            return false;
        }
        ProductBarcode::create(['product_id' => $productId, 'barcode' => $barcode, 'quantity' => 1]);

        return true;
    }
}

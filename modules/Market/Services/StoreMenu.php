<?php

namespace Modules\Market\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Market\Models\Store;
use Modules\Orders\Contracts\ProductOptions;

/** A store's menu: the catalog's sellable products of its categories, with photos, options and sizes. */
class StoreMenu
{
    private ?array $catalog = null;

    private ?array $options = null;

    private ?array $details = null;

    public function __construct(private ProductCatalog $products, private ProductOptions $productOptions) {}

    /**
     * Sections in the catalog's order. Sizes (variants) sit inside their parent product.
     *
     * @return list<array{id: int, name: string, items: list<array>}>
     */
    public function sections(Store $store, bool $withSoldOut = true): array
    {
        $wanted = $this->categoriesOf($store);
        $sections = [];
        foreach ($this->catalog()['categories'] as $category) {
            if ($wanted === null || isset($wanted[$category['id']])) {
                $sections[$category['id']] = ['id' => $category['id'], 'name' => $category['name'], 'items' => []];
            }
        }
        foreach ($this->items() as $item) {
            if (isset($sections[$item['category_id']]) && ($withSoldOut || $item['available'])) {
                $sections[$item['category_id']]['items'][] = $item;
            }
        }

        return array_values(array_filter($sections, fn ($s) => $s['items'] !== []));
    }

    /** @return list<array{id: int, name: string}> its categories, the ones without products too */
    public function categories(Store $store): array
    {
        $wanted = $this->categoriesOf($store);

        return array_values(array_filter($this->catalog()['categories'], fn ($c) => $wanted === null || isset($wanted[$c['id']])));
    }

    /** @return array<int, array> the store's orderable products by id: sizes too, parents with sizes left out */
    public function orderable(Store $store): array
    {
        $out = [];
        foreach ($this->sections($store) as $section) {
            foreach ($section['items'] as $item) {
                if ($item['variants']) {
                    foreach ($item['variants'] as $variant) {
                        $out[$variant['id']] = ['price' => $variant['price'], 'available' => $variant['available'], 'name' => $variant['full_name'], 'groups' => $variant['groups']];
                    }
                } else {
                    $out[$item['id']] = ['price' => $item['price'], 'available' => $item['available'], 'name' => $item['name'], 'groups' => $item['groups']];
                }
            }
        }

        return $out;
    }

    /** @return list<array> products marked popular, of a store */
    public function popular(Store $store): array
    {
        $items = [];
        foreach ($this->sections($store, withSoldOut: false) as $section) {
            array_push($items, ...array_filter($section['items'], fn ($i) => $i['popular']));
        }

        return $items;
    }

    /** @return list<array> every product shown once, its sizes inside it */
    private function items(): array
    {
        $variants = [];
        foreach ($this->catalog()['products'] as $p) {
            if ($p['parent_id']) {
                $variants[$p['parent_id']][] = $p;
            }
        }
        $details = $this->details ??= DB::table('market_product_details')->get()->keyBy('product_id')->all();
        $items = [];
        foreach ($this->catalog()['products'] as $p) {
            if ($p['parent_id'] || $p['weighable']) {
                continue; // weighed at the counter: its price is not known when ordering
            }
            $sizes = array_map(fn ($v) => [
                'id' => $v['id'], 'name' => $v['variant'] ?? $v['name'], 'full_name' => $v['name'], 'price' => $v['price'],
                'available' => $v['available'] && $p['available'], 'groups' => $this->groups($v['id']),
            ], $variants[$p['id']] ?? []);
            $detail = $details[$p['id']] ?? null;
            $items[] = [
                'id' => $p['id'], 'category_id' => $p['category_id'], 'name' => $p['name'], 'description' => $detail?->description,
                'price' => $sizes ? min(array_column($sizes, 'price')) : $p['price'],
                'image' => $p['image'] ? url($p['image']) : null, 'art' => $detail?->art, 'popular' => (bool) ($detail?->is_popular),
                'available' => $sizes ? (bool) array_filter(array_column($sizes, 'available')) : $p['available'],
                'variants' => $sizes, 'groups' => $this->groups($p['id']),
            ];
        }

        return $items;
    }

    /**
     * @return list<array> the option groups (extras, sauces) of a product
     */
    private function groups(int $productId): array
    {
        $all = $this->options ??= $this->productOptions->all();
        $ids = $all['products'][$productId] ?? [];

        return array_values(array_filter(array_map(fn ($id) => $all['groups'][$id] ?? null, $ids)));
    }

    /** @return array<int, true>|null the store's categories and everything under them; null = the whole catalog */
    private function categoriesOf(Store $store): ?array
    {
        if ($store->category_ids === null) {
            return null;
        }
        $wanted = array_fill_keys(array_map('intval', $store->category_ids), true);
        do {
            $before = count($wanted);
            foreach ($this->catalog()['categories'] as $c) {
                if ($c['parent_id'] && isset($wanted[$c['parent_id']])) {
                    $wanted[$c['id']] = true;
                }
            }
        } while (count($wanted) > $before);

        return $wanted;
    }

    private function catalog(): array
    {
        // The version moves with any change to a product, so a sold out item leaves the app at once.
        $read = function () {
            $all = $this->products->posCatalog();

            return ['products' => $all['products'], 'categories' => $all['categories']];
        };
        $version = $this->products->version();

        // It counts in seconds: within the same one another change may follow, so nothing is kept yet.
        return $this->catalog ??= now()->getTimestamp() - $version < 2 ? $read() : Cache::remember('market.catalog.'.$version, 60, $read);
    }
}

<?php

namespace Modules\WameedLink\Services;

use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Contracts\StockLevels;
use Modules\WameedLink\Support\Link;

/** What this shop sells on Wameed, in the words of the app. */
class ShopMenu
{
    private const MOST_SIZES = 12;

    public function __construct(private ProductCatalog $catalog, private StockLevels $stock) {}

    /**
     * @return array{items: list<array>, left_out: list<array{name: string, why: string}>, images: array<string, string>}
     */
    public function read(int $most): array
    {
        $options = Link::options();
        $all = $this->catalog->posCatalog();
        $categories = array_column($all['categories'], null, 'id');
        $wanted = $options['categories'] === null ? null : $this->under($options['categories'], $categories);
        $onHand = $options['stock'] ? $this->stock->onHand() : null;
        $available = fn (array $p) => $p['available'] && ($onHand === null || $p['type'] !== 'stockable' || (float) ($onHand[$p['id']] ?? 0) > 0);

        $sizes = [];
        foreach ($all['products'] as $p) {
            if ($p['parent_id']) {
                $sizes[$p['parent_id']][] = $p;
            }
        }
        $items = $leftOut = $images = [];
        foreach ($all['products'] as $p) {
            if ($p['parent_id'] || ($wanted !== null && ! isset($wanted[$p['category_id']]))) {
                continue;
            }
            $own = $sizes[$p['id']] ?? [];
            $prices = array_column($own ?: [$p], 'price');
            $names = array_map(fn ($s) => mb_substr(trim($s['variant'] ?? $s['name']), 0, 40), $own);
            $why = match (true) {
                $p['weighable'] => 'weighed',
                min($prices) < 1 => 'no_price',
                (bool) array_filter([$p, ...$own], fn ($x) => (bool) array_filter($x['taxes'], fn ($t) => ! $t['price_include'])) => 'tax_on_top',
                count($own) > self::MOST_SIZES || count(array_unique($names)) !== count($own) => 'sizes',
                count($items) >= $most => 'too_many',
                default => null,
            };
            if ($why) {
                $leftOut[] = ['name' => $p['name'], 'why' => $why];

                continue;
            }
            $ref = (string) $p['id'];
            if ($path = $this->imagePath($p['image'])) {
                $images[$ref] = $path;
            }
            $items[] = [
                'ref' => $ref, 'name' => mb_substr(trim($p['name']), 0, 80), 'price' => min($prices),
                'section' => mb_substr(trim((string) ($categories[$p['category_id']]['name'] ?? '')), 0, 40),
                'available' => $own ? $p['available'] : $available($p), 'photo' => $path ? md5($path) : null,
                'sizes' => array_map(fn ($s, $name) => ['ref' => (string) $s['id'], 'name' => $name, 'price' => $s['price'], 'available' => $available($s)], $own, $names),
            ];
        }

        return ['items' => $items, 'left_out' => $leftOut, 'images' => $images];
    }

    /** @return array<int, true> the categories and everything inside them */
    private function under(array $ids, array $categories): array
    {
        $wanted = array_fill_keys(array_map('intval', $ids), true);
        do {
            $before = count($wanted);
            foreach ($categories as $c) {
                if ($c['parent_id'] && isset($wanted[$c['parent_id']])) {
                    $wanted[$c['id']] = true;
                }
            }
        } while (count($wanted) > $before);

        return $wanted;
    }

    /** The photo's place on the public disk, from its address. */
    private function imagePath(?string $url): ?string
    {
        $path = $url ? rawurldecode((string) parse_url($url, PHP_URL_PATH)) : '';
        $at = strpos($path, '/storage/');

        return $at === false || str_contains($path, '..') ? null : substr($path, $at + 9);
    }
}

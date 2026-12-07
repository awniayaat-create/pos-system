<?php

namespace Modules\Pricelists\Support;

use App\Core\Money\Money;

/**
 * Picks a product's price from a price list. Its JavaScript twin is
 * modules/Pricelists/resources/js/pricelists.js; both are checked against
 * modules/Pricelists/Tests/pricelist-cases.json.
 *
 * A rule applies to a product (or its variants through parent_id), a
 * category, or everything, from a minimum quantity. The most specific rule
 * wins (product, then parent product, then category, then everything); among
 * those, the highest minimum quantity reached; then the oldest rule.
 * "fixed" sets the unit price; "percent" takes that percent off the catalog
 * price (a negative percent adds to it).
 */
final class PricelistEngine
{
    /**
     * @param  list<array{id: int, product_id: ?int, category_id: ?int, min_quantity: string, type: string, fixed_price: int, percent: string}>  $items
     * @param  array{id: int, parent_id: ?int, category_id: ?int, price: int}  $product
     */
    public static function priceFor(array $items, array $product, string $quantity): ?int
    {
        $qty = abs(Money::fromMajor($quantity, 3));
        $best = null;
        $bestRank = null;
        foreach ($items as $item) {
            $rank = self::specificity($item, $product);
            if ($rank === null || $qty < Money::fromMajor((string) $item['min_quantity'], 3)) {
                continue;
            }
            $key = [$rank, Money::fromMajor((string) $item['min_quantity'], 3), -$item['id']];
            if ($bestRank === null || $key > $bestRank) {
                $best = $item;
                $bestRank = $key;
            }
        }
        if ($best === null) {
            return null;
        }

        return $best['type'] === 'fixed'
            ? (int) $best['fixed_price']
            : max(0, $product['price'] - Money::percent($product['price'], (string) $best['percent']));
    }

    private static function specificity(array $item, array $product): ?int
    {
        if ($item['product_id'] !== null) {
            return match ($item['product_id']) {
                $product['id'] => 3,
                $product['parent_id'] ?? null => 2,
                default => null,
            };
        }
        if ($item['category_id'] !== null) {
            return $item['category_id'] === ($product['category_id'] ?? null) ? 1 : null;
        }

        return 0;
    }
}

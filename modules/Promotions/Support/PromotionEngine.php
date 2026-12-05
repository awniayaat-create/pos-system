<?php

namespace Modules\Promotions\Support;

use App\Core\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Which discount a promotion gives one line. Its JavaScript twin is
 * modules/Promotions/resources/js/promotions.js; both are checked against
 * modules/Promotions/Tests/promotion-cases.json.
 *
 * Promotions are arrays: {id, name, type: percent|buy_x_get_y, applies_to: all|product|category,
 * product_ids, category_ids, percent, min_qty, buy_qty, free_qty, starts_on, ends_on,
 * weekdays (0 = Sunday), time_from, time_to ("HH:MM"), is_active}.
 * Local time is {date: "YYYY-MM-DD", weekday: 0-6, minutes: since midnight} in the shop's time zone.
 */
final class PromotionEngine
{
    /** @return array{date: string, weekday: int, minutes: int} */
    public static function localTime(CarbonImmutable $at, string $timezone): array
    {
        $local = $at->setTimezone($timezone);

        return ['date' => $local->format('Y-m-d'), 'weekday' => (int) $local->format('w'), 'minutes' => $local->hour * 60 + $local->minute];
    }

    /** @param  array{id: int, category_id: ?int}  $product */
    public static function applies(array $promo, array $product, array $local): bool
    {
        if (! ($promo['is_active'] ?? false)) {
            return false;
        }
        if (! empty($promo['starts_on']) && $local['date'] < $promo['starts_on']) {
            return false;
        }
        if (! empty($promo['ends_on']) && $local['date'] > $promo['ends_on']) {
            return false;
        }
        if (! empty($promo['weekdays']) && ! in_array($local['weekday'], $promo['weekdays'], true)) {
            return false;
        }
        if (! empty($promo['time_from']) && ! empty($promo['time_to'])) {
            $from = self::minutes($promo['time_from']);
            $to = self::minutes($promo['time_to']);
            $inside = $from <= $to ? $local['minutes'] >= $from && $local['minutes'] < $to : $local['minutes'] >= $from || $local['minutes'] < $to;
            if (! $inside) {
                return false;
            }
        }

        return match ($promo['applies_to'] ?? 'all') {
            'product' => in_array($product['id'], $promo['product_ids'] ?? [], true),
            'category' => in_array($product['category_id'] ?? null, $promo['category_ids'] ?? [], true),
            default => true,
        };
    }

    /** @return array{percent: string, amount: int}|null */
    public static function discountFor(array $promo, array $product, string $quantity, int $unitPrice, array $local): ?array
    {
        if (! self::applies($promo, $product, $local)) {
            return null;
        }
        $qtyMilli = Money::fromMajor($quantity, 3);
        if ($qtyMilli <= 0) {
            return null;
        }
        if ($promo['type'] === 'percent') {
            if ($qtyMilli < Money::fromMajor((string) ($promo['min_qty'] ?? '0'), 3)) {
                return null;
            }

            return ['percent' => (string) $promo['percent'], 'amount' => 0];
        }
        if ($promo['type'] === 'buy_x_get_y') {
            $buy = (int) $promo['buy_qty'];
            $free = (int) $promo['free_qty'];
            if ($buy <= 0 || $free <= 0) {
                return null;
            }
            $freeUnits = intdiv($qtyMilli, ($buy + $free) * 1000) * $free;

            return $freeUnits > 0 ? ['percent' => '0', 'amount' => $unitPrice * $freeUnits] : null;
        }

        return null;
    }

    /** @return array{promotion_id: int, name: string, percent: string, amount: int}|null */
    public static function bestFor(array $promotions, array $product, string $quantity, int $unitPrice, array $local): ?array
    {
        $gross = Money::divRound($unitPrice * Money::fromMajor($quantity, 3), 1000);
        usort($promotions, fn ($a, $b) => $a['id'] <=> $b['id']);
        $best = null;
        foreach ($promotions as $promo) {
            $d = self::discountFor($promo, $product, $quantity, $unitPrice, $local);
            if (! $d) {
                continue;
            }
            $value = min($gross, Money::percent($gross, $d['percent']) + $d['amount']);
            if (! $best || $value > $best['value']) {
                $best = ['promotion_id' => $promo['id'], 'name' => $promo['name'], 'percent' => $d['percent'], 'amount' => $d['amount'], 'value' => $value];
            }
        }
        if (! $best) {
            return null;
        }
        unset($best['value']);

        return $best;
    }

    private static function minutes(string $hhmm): int
    {
        [$h, $m] = array_pad(explode(':', $hhmm), 2, '0');

        return (int) $h * 60 + (int) $m;
    }
}

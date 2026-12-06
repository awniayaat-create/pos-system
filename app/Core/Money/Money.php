<?php

namespace App\Core\Money;

use InvalidArgumentException;

/**
 * Amounts of money as integers in the currency's smallest unit (fils, cents).
 * Never use floats for money: see docs/adr/0001-money-as-integers.md.
 *
 * The JavaScript twin is resources/js/pos-app/engine/money.js; both must
 * agree on every case in tests/fixtures/pricing-cases.json.
 */
final class Money
{
    public static function decimals(): int
    {
        return (int) config('pos.currency_decimals', 0);
    }

    public static function currency(): string
    {
        return (string) config('pos.currency', 'IQD');
    }

    /** "12.50" (major units, as typed by a person) → 1250 minor units. */
    public static function fromMajor(string|int|float $amount, ?int $decimals = null): int
    {
        $decimals ??= self::decimals();
        $value = trim((string) $amount);
        if (! preg_match('/^-?\d+(\.\d+)?$/', $value)) {
            throw new InvalidArgumentException("Not an amount: {$value}");
        }

        $negative = str_starts_with($value, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($value, '-')), 2, '');
        $fraction = str_pad($fraction, $decimals + 1, '0');
        $minor = (int) $whole * (10 ** $decimals) + (int) substr($fraction, 0, $decimals);
        if ((int) $fraction[$decimals] >= 5) {
            $minor++; // round half up on the first dropped digit
        }

        return $negative ? -$minor : $minor;
    }

    /** 1250 → "12.50" */
    public static function toMajor(int $minor, ?int $decimals = null): string
    {
        $decimals ??= self::decimals();
        if ($decimals === 0) {
            return (string) $minor;
        }
        $sign = $minor < 0 ? '-' : '';
        $abs = abs($minor);

        return $sign.intdiv($abs, 10 ** $decimals).'.'.str_pad((string) ($abs % (10 ** $decimals)), $decimals, '0', STR_PAD_LEFT);
    }

    /** 1250000 → "1,250,000 IQD" (the currency code is translated: IQD → د.ع) */
    public static function format(int $minor, ?int $decimals = null): string
    {
        $decimals ??= self::decimals();

        return number_format($minor / (10 ** $decimals), $decimals).' '.__(self::currency());
    }

    /**
     * Integer division rounded half away from zero, the one rounding rule
     * used for every money calculation.
     */
    public static function divRound(int $numerator, int $denominator): int
    {
        if ($denominator === 0) {
            throw new InvalidArgumentException('Division by zero.');
        }
        $negative = ($numerator < 0) !== ($denominator < 0);
        $n = abs($numerator);
        $d = abs($denominator);
        $q = intdiv(2 * $n + $d, 2 * $d);

        return $negative ? -$q : $q;
    }

    /**
     * An amount in another currency (its minor units and decimals) in this currency's
     * minor units, at a rate of local major units per one foreign major unit ("1310.5").
     */
    public static function convert(int $foreignMinor, int $foreignDecimals, string|int|float $rate, ?int $decimals = null): int
    {
        $decimals ??= self::decimals();
        $rateMicro = self::fromMajor((string) $rate, 6);

        return self::divRound($foreignMinor * $rateMicro * (10 ** $decimals), (10 ** $foreignDecimals) * 1_000_000);
    }

    /** A percentage (may have decimals, e.g. "7.5") of an amount, rounded. */
    public static function percent(int $amount, string|int|float $percent): int
    {
        // Percent in hundredths of a percent keeps the maths integral (7.5% → 750).
        $basisPoints = self::fromMajor((string) $percent, 2);

        return self::divRound($amount * $basisPoints, 10000);
    }

    /**
     * Round to a step (cash rounding, e.g. 250 IQD). Mode: nearest (half away
     * from zero), down (towards zero, in the customer's favour) or up (away from zero).
     */
    public static function roundTo(int $amount, int $step, string $mode = 'nearest'): int
    {
        if ($step <= 1) {
            return $amount;
        }

        $sign = $amount < 0 ? -1 : 1;
        $abs = abs($amount);

        return match ($mode) {
            'down' => $sign * intdiv($abs, $step) * $step,
            'up' => $sign * intdiv($abs + $step - 1, $step) * $step,
            default => self::divRound($amount, $step) * $step,
        };
    }

    /**
     * Split an amount across weights so the parts add up exactly to the
     * amount (largest remainder). Used to spread an order discount over lines.
     *
     * @param  list<int>  $weights
     * @return list<int>
     */
    public static function allocate(int $amount, array $weights): array
    {
        $total = array_sum($weights);
        if ($total === 0) {
            return array_fill(0, count($weights), 0);
        }

        $parts = [];
        $remainders = [];
        foreach ($weights as $i => $weight) {
            $exact = $amount * $weight;
            $parts[$i] = intdiv($exact, $total);
            $remainders[$i] = abs($exact % $total);
        }

        $left = $amount - array_sum($parts);
        arsort($remainders);
        foreach (array_keys($remainders) as $i) {
            if ($left === 0) {
                break;
            }
            $parts[$i] += $left > 0 ? 1 : -1;
            $left += $left > 0 ? -1 : 1;
        }

        return $parts;
    }
}

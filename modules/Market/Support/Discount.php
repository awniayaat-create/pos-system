<?php

namespace Modules\Market\Support;

use App\Models\Setting;

/** Money off the food: a percent with a most, or a fixed amount, in steps people can pay in cash. */
final class Discount
{
    public static function of(int $subtotal, int $percent, int $amount): int
    {
        $off = $percent > 0 ? intdiv($subtotal * $percent, 100) : $amount;
        if ($percent > 0 && $amount > 0) {
            $off = min($off, $amount);
        }
        $step = max(1, (int) Setting::get('pricing.cash_rounding', 0));

        return max(0, min($subtotal, intdiv($off, $step) * $step));
    }
}

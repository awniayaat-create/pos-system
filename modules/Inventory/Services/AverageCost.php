<?php

namespace Modules\Inventory\Services;

use App\Core\Money\Money;
use Modules\Inventory\Models\StockQuant;

/**
 * Average cost (AVCO): each receipt blends its unit cost with the cost of
 * what is already on the shelves, weighted by quantity.
 */
class AverageCost
{
    /** @param  int  $receivedMilli  quantity in thousandths */
    public function blend(int $productId, int $currentCost, int $receivedMilli, int $unitCost): int
    {
        $onHand = 0;
        foreach (StockQuant::where('product_id', $productId)->whereHas('location', fn ($q) => $q->where('type', 'internal'))->pluck('quantity') as $q) {
            $onHand += Money::fromMajor((string) $q, 3);
        }

        return self::compute($onHand, $currentCost, $receivedMilli, $unitCost);
    }

    /** Pure formula, quantities in thousandths. Negative or empty stock takes the new cost. */
    public static function compute(int $onHandMilli, int $currentCost, int $receivedMilli, int $unitCost): int
    {
        if ($onHandMilli <= 0) {
            return $unitCost;
        }

        return Money::divRound($onHandMilli * $currentCost + $receivedMilli * $unitCost, $onHandMilli + $receivedMilli);
    }
}

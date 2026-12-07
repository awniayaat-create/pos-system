<?php

namespace Modules\Pricing\Contracts;

use Modules\Pricing\Data\PricedOrder;
use Modules\Pricing\Data\PriceLine;

interface PriceCalculator
{
    /**
     * @param  list<PriceLine>  $lines
     * @param  string  $orderDiscountPercent  discount on the whole order, spread over the lines
     * @param  int  $cashRounding  round the total to this step (0 = none)
     * @param  string  $roundingMode  nearest | down | up
     * @param  string  $servicePercent  service charge on the lines' totals (dine-in), untaxed
     */
    public function price(array $lines, string $orderDiscountPercent = '0', int $cashRounding = 0, string $roundingMode = 'nearest', string $servicePercent = '0'): PricedOrder;
}

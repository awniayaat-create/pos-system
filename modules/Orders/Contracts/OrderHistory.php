<?php

namespace Modules\Orders\Contracts;

use Modules\Orders\Data\OrderData;

/** Paid orders, oldest first, for modules that rebuild what they derive from them (reports). */
interface OrderHistory
{
    /** @param  callable(OrderData): void  $each */
    public function each(callable $each, int $chunk = 200): int;
}

<?php

namespace Modules\Orders\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Orders\Data\OrderData;

/** A sale or a refund was recorded. Inventory moves stock, Customers updates balances, ... */
class OrderPaid implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly OrderData $order) {}
}

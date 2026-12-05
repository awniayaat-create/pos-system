<?php

namespace Modules\Orders\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Every kitchen ticket of an order sent through KitchenQueue is ready (the reference given when sending). */
class KitchenOrderReady
{
    use Dispatchable;

    public function __construct(public readonly string $reference) {}
}

<?php

namespace Modules\WameedLink\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\WameedLink\Models\WameedOrder;
use Modules\WameedLink\Services\WameedOrders;

/** Tells Wameed at once. Without a connection it stays written down, and wameed:sync sends it later. */
class PushOrder implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(private int $orderId) {}

    public function handle(WameedOrders $orders): void
    {
        if ($order = WameedOrder::whereNotNull('want')->find($this->orderId)) {
            $orders->push($order);
        }
    }
}

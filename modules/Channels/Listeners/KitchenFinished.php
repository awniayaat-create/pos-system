<?php

namespace Modules\Channels\Listeners;

use Modules\Channels\Models\ChannelOrder;
use Modules\Channels\Services\ChannelOrderBook;
use Modules\Orders\Events\KitchenOrderReady;

/** The kitchen bumped every ticket of a delivery order: it waits for its driver. */
class KitchenFinished
{
    public function __construct(private ChannelOrderBook $book) {}

    public function handle(KitchenOrderReady $event): void
    {
        if ($order = ChannelOrder::where('uuid', $event->reference)->first()) {
            $this->book->ready($order);
        }
    }
}

<?php

namespace Modules\Channels\Listeners;

use Modules\Channels\Services\ChannelOrderBook;
use Modules\Orders\Events\OrderPaid;

/** A register took the money for a delivery order (the order carries its uuid). */
class ChannelOrderPaid
{
    public function __construct(private ChannelOrderBook $book) {}

    public function handle(OrderPaid $event): void
    {
        if ($event->order->channel && $event->order->clientUuid && ! $event->order->isRefund) {
            $this->book->paid($event->order->clientUuid, $event->order->id);
        }
    }
}

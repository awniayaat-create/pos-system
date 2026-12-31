<?php

namespace Modules\WameedLink\Listeners;

use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Events\ChannelOrderChanged;
use Modules\WameedLink\Jobs\PushOrder;
use Modules\WameedLink\Models\WameedOrder;
use Modules\WameedLink\Support\Link;

/** The till accepted, finished or cancelled an app order: written down first, then sent. */
class TellWameed
{
    public function __construct(private ChannelOrders $orders) {}

    public function handle(ChannelOrderChanged $event): void
    {
        if ($event->channel !== Link::CHANNEL || ! in_array($event->state, ['accepted', 'ready', 'delivered', 'cancelled'], true)) {
            return;
        }
        $order = $this->orders->find($event->uuid);
        $row = $order?->externalId ? WameedOrder::where('uuid', $order->externalId)->first() : null;
        // What Wameed said first needs no answer; and its driver, not the till, says that a delivery arrived.
        if (! $row || WameedOrder::RANK[$row->state] >= WameedOrder::RANK[$event->state] || ($event->state === 'delivered' && $order->address !== null)) {
            return;
        }
        $row->update(['want' => $event->state, 'reason' => $event->state === 'cancelled' ? mb_substr((string) $order->cancelReason, 0, 200) ?: null : null, 'done' => false, 'error' => null]);
        PushOrder::dispatch($row->id);
    }
}

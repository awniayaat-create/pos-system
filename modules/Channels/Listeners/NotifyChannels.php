<?php

namespace Modules\Channels\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Catalog\Events\ProductAvailabilityChanged;
use Modules\Channels\Events\ChannelOrderChanged;
use Modules\Channels\Models\ChannelOrder;
use Modules\Channels\Services\ChannelWebhooks;

/** Pushes sold out items and order states to the apps, off the request (queued). */
class NotifyChannels implements ShouldQueue
{
    public function __construct(private ChannelWebhooks $webhooks, private ProductCatalog $catalog) {}

    public function handle(ProductAvailabilityChanged|ChannelOrderChanged $event): void
    {
        if ($event instanceof ProductAvailabilityChanged) {
            $product = $this->catalog->find($event->productId);
            $this->webhooks->broadcast('menu.availability', ['product_id' => $event->productId, 'sku' => $product?->sku, 'available' => $event->available]);

            return;
        }
        $order = ChannelOrder::with('channel')->where('uuid', $event->uuid)->first();
        if ($order && $order->external_id) {
            $this->webhooks->send($order->channel, 'order.state', [
                'external_id' => $order->external_id, 'number' => $order->number, 'state' => $event->state, 'courier' => $order->courier,
            ]);
        }
    }
}

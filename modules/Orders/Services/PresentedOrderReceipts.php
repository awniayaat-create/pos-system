<?php

namespace Modules\Orders\Services;

use Modules\Orders\Contracts\OrderReceipts;
use Modules\Orders\Models\Order;

class PresentedOrderReceipts implements OrderReceipts
{
    public function __construct(private OrderPresenter $presenter) {}

    public function byUuid(string $uuid): ?array
    {
        $order = Order::where('client_uuid', $uuid)->first();

        return $order ? $this->presenter->present($order) : null;
    }
}

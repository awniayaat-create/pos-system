<?php

namespace Modules\Orders\Services;

use Modules\Orders\Contracts\OrderHistory;
use Modules\Orders\Models\Order;

class EloquentOrderHistory implements OrderHistory
{
    public function each(callable $each, int $chunk = 200): int
    {
        $count = 0;
        Order::query()->where('state', 'paid')->with('lines', 'payments')->chunkById($chunk, function ($orders) use ($each, &$count) {
            foreach ($orders as $order) {
                $each($order->toData());
                $count++;
            }
        });

        return $count;
    }
}

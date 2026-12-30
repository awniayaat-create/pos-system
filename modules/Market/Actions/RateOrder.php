<?php

namespace Modules\Market\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Store;
use Modules\Market\Support\MarketRejected;

/** One rating per delivered order; the store's average moves with it. */
class RateOrder
{
    public function __invoke(MarketOrder $order, string $state, int $stars, ?int $driverStars, ?string $comment): MarketOrder
    {
        if ($state !== 'delivered') {
            throw new MarketRejected('state', __('You can rate the order once it is delivered.'), [], 409);
        }

        return DB::transaction(function () use ($order, $stars, $driverStars, $comment) {
            $order = MarketOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->stars !== null) {
                throw new MarketRejected('rated', __('You have rated this order already.'), [], 409);
            }
            $order->update(['stars' => $stars, 'driver_stars' => $driverStars, 'comment' => $comment]);
            if ($order->store_id) {
                Store::whereKey($order->store_id)->update(['rating_sum' => DB::raw('rating_sum + '.$stars), 'rating_count' => DB::raw('rating_count + 1')]);
            }

            return $order;
        });
    }
}

<?php

namespace Modules\Channels\Services;

use Modules\Channels\Models\ChannelOrder;
use Modules\Orders\Contracts\AgreedPrices;

/** A channel order is paid at the prices the customer saw when ordering. */
class ChannelAgreedPrices implements AgreedPrices
{
    public function forOrder(string $uuid): array
    {
        $prices = [];
        foreach (ChannelOrder::where('uuid', $uuid)->first()?->lines ?? [] as $line) {
            $prices[(int) $line['product_id']][] = (int) $line['unit_price'];
        }

        return $prices;
    }

    public function discountsForOrder(string $uuid): array
    {
        $discounts = [];
        foreach (ChannelOrder::where('uuid', $uuid)->first()?->lines ?? [] as $line) {
            if (! empty($line['discount_amount'])) {
                $discounts[(int) $line['product_id']][] = (int) $line['discount_amount'];
            }
        }

        return $discounts;
    }
}

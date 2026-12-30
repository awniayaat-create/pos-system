<?php

namespace Modules\Market\Services;

use App\Models\Setting;
use Modules\Catalog\Contracts\CatalogExchange;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Market\Models\Account;

/** Where the app meets the rest of the system: its order channel, the fee product and the customers' list. */
class MarketChannel
{
    public const CODE = 'qalaa';

    public function __construct(private ChannelOrders $orders, private ProductCatalog $catalog, private CatalogExchange $exchange, private CustomerDirectory $customers) {}

    /** The channel's code, with everything an order needs in place. */
    public function ready(): string
    {
        $this->orders->ensureChannel(self::CODE, __('Wameed delivery'), 'web', '#2340d9');
        $sku = (string) Setting::get('channels.delivery_fee_sku', 'DELIVERY');
        if (! $this->catalog->findBySkus([$sku])) {
            $this->exchange->import(['products' => [[
                'sku' => $sku, 'name' => __('Delivery fee'), 'category' => null, 'type' => 'service', 'uom' => 'unit', 'price' => 3000, 'is_active' => true, 'pos_visible' => false,
            ]]]);
        }

        return self::CODE;
    }

    /** The shop's customer behind an app account, found by phone or added with the first order. */
    public function customerFor(Account $account): int
    {
        if ($account->customer_id && $this->customers->findMany([$account->customer_id])) {
            return $account->customer_id;
        }
        $customer = $this->customers->findByPhone($account->phone) ?? $this->customers->create($account->name, $account->localPhone());
        $account->update(['customer_id' => $customer->id]);

        return $customer->id;
    }
}

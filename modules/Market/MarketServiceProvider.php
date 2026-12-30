<?php

namespace Modules\Market;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use App\Core\Settings\SettingsRegistry;
use Illuminate\Support\Facades\Event;
use Modules\Channels\Data\ChannelOrderData;
use Modules\Channels\Events\ChannelOrderChanged;
use Modules\Market\Console\SampleMarket;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Services\AppServices;
use Modules\Market\Services\MarketChannel;
use Modules\Market\Services\OrderView;

class MarketServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Market';
    }

    protected function bootModule(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SampleMarket::class]);
        }
        $settings = $this->app->make(SettingsRegistry::class);
        $settings->register('market.enabled', 'Qalaa delivery app', 'boolean', true, 'The customers\' app takes orders');
        $settings->register('market.support_phone', 'Qalaa delivery app', 'text', null, 'Phone number customers call for help');
        $settings->register('market.errands', 'Qalaa delivery app', 'boolean', true, 'Errands: a driver picks something up or buys it for the customer');
        $settings->register('market.errand_fee', 'Qalaa delivery app', 'number', 3000, 'Errand fee for the first kilometres');
        $settings->register('market.errand_base_km', 'Qalaa delivery app', 'number', 3, 'Kilometres the errand fee covers');
        $settings->register('market.errand_per_km', 'Qalaa delivery app', 'number', 500, 'Errand price for each kilometre after');
        $settings->register('market.errand_max_km', 'Qalaa delivery app', 'number', 30, 'Longest errand (kilometres, 0 = no limit)');
        $settings->register('market.center_lat', 'Qalaa delivery app', 'number', 35.4681, 'Where the map opens: latitude');
        $settings->register('market.center_lng', 'Qalaa delivery app', 'number', 44.3922, 'Where the map opens: longitude');
        $settings->register('market.map_tiles', 'Qalaa delivery app', 'text', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', 'Map tiles address');

        $settings->register('market.points', 'Qalaa delivery app', 'boolean', true, 'Points: each delivered order earns some, and they buy a free delivery');
        $settings->register('market.points_per_order', 'Qalaa delivery app', 'number', 10, 'Points for each delivered order');
        $settings->register('market.points_goal', 'Qalaa delivery app', 'number', 100, 'Points a free delivery costs');
        $settings->register('market.wheel', 'Qalaa delivery app', 'boolean', true, 'Wheel of luck: one free turn a day');
        $settings->register('market.code_days', 'Qalaa delivery app', 'number', 7, 'Days a won code works');
        $settings->register('market.jobs', 'Qalaa delivery app', 'boolean', true, 'Job seekers: people offer their work, once you approve them');
        $settings->register('market.join', 'Qalaa delivery app', 'boolean', true, 'Join us: drivers and shops apply from the app');

        // A cancelled order gives its code back.
        Event::listen(ChannelOrderChanged::class, function (ChannelOrderChanged $event) {
            if ($event->state === 'cancelled' && $event->channel === MarketChannel::CODE) {
                MarketOrder::where('uuid', $event->uuid)->update(['coupon_id' => null]);
            }
            // Delivered, or paid at the register when the customer picks it up: whichever comes first counts, once.
            if (in_array($event->state, ['delivered', 'paid'], true) && $event->channel === MarketChannel::CODE) {
                $this->app->make(AppServices::class)->earn($event->uuid);
            }
        });

        // The driver app says where to pick the order up and what an errand is about.
        $this->app->make(Hooks::class)->add('driver.order', function (array $row, ChannelOrderData $order) {
            if ($order->channel !== MarketChannel::CODE || ! ($own = MarketOrder::with('store')->where('uuid', $order->uuid)->first())) {
                return $row;
            }
            $store = $own->store;
            $row['pickup'] = $store
                ? ['name' => $store->name, 'phone' => $store->phone, 'address' => $store->address, 'lat' => $store->lat, 'lng' => $store->lng]
                : ($own->errand ? ['name' => null] + $own->errand['pickup'] : null);
            $row['note'] = OrderView::ownNote($order->note, $store?->name);
            $row['errand'] = $own->errand ? ['type' => $own->errand['type'], 'what' => $own->errand['what']] : null;

            return $row;
        });
    }
}

<?php

namespace Modules\Market;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use App\Core\Settings\SettingsRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Modules\Channels\Data\ChannelOrderData;
use Modules\Channels\Events\ChannelOrderChanged;
use Modules\Market\Console\RunRepeatsCommand;
use Modules\Market\Console\SampleMarket;
use Modules\Market\Models\Change;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Problem;
use Modules\Market\Services\AppServices;
use Modules\Market\Services\Dues;
use Modules\Market\Services\Invites;
use Modules\Market\Services\MarketChannel;
use Modules\Market\Services\Notices;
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
            $this->commands([SampleMarket::class, RunRepeatsCommand::class]);
            $this->callAfterResolving(Schedule::class, fn (Schedule $s) => $s->command('market:repeats')->everyFiveMinutes()->withoutOverlapping(10));
        }
        $settings = $this->app->make(SettingsRegistry::class);
        $settings->register('market.enabled', 'Wameed delivery app', 'boolean', true, 'The customers\' app takes orders');
        $settings->register('market.support_phone', 'Wameed delivery app', 'text', null, 'Phone number customers call for help');
        $settings->register('market.errands', 'Wameed delivery app', 'boolean', true, 'Errands: a driver picks something up or buys it for the customer');
        $settings->register('market.errand_fee', 'Wameed delivery app', 'number', 3000, 'Errand fee for the first kilometres');
        $settings->register('market.errand_base_km', 'Wameed delivery app', 'number', 3, 'Kilometres the errand fee covers');
        $settings->register('market.errand_per_km', 'Wameed delivery app', 'number', 500, 'Errand price for each kilometre after');
        $settings->register('market.errand_max_km', 'Wameed delivery app', 'number', 30, 'Longest errand (kilometres, 0 = no limit)');
        $settings->register('market.center_lat', 'Wameed delivery app', 'number', 35.4681, 'Where the map opens: latitude');
        $settings->register('market.center_lng', 'Wameed delivery app', 'number', 44.3922, 'Where the map opens: longitude');
        $settings->register('market.map_tiles', 'Wameed delivery app', 'text', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', 'Map tiles address');

        $settings->register('market.points', 'Wameed delivery app', 'boolean', true, 'Points: each delivered order earns some, and they buy a free delivery');
        $settings->register('market.points_per_order', 'Wameed delivery app', 'number', 10, 'Points for each delivered order');
        $settings->register('market.points_goal', 'Wameed delivery app', 'number', 100, 'Points a free delivery costs');
        $settings->register('market.wheel', 'Wameed delivery app', 'boolean', true, 'Wheel of luck: one free turn a day');
        $settings->register('market.code_days', 'Wameed delivery app', 'number', 7, 'Days a won code works');
        $settings->register('market.jobs', 'Wameed delivery app', 'boolean', true, 'Job seekers: people offer their work, once you approve them');
        $settings->register('market.join', 'Wameed delivery app', 'boolean', true, 'Join us: drivers and shops apply from the app');

        $settings->register('market.commission', 'Wameed delivery app', 'number', 0, 'Commission of new sellers (percent of the food)');

        $settings->register('market.invite', 'Wameed delivery app', 'boolean', true, 'Invite a friend: both get money off');
        $settings->register('market.invite_amount', 'Wameed delivery app', 'number', 2000, 'Money off for the friend and for who invited them');
        $settings->register('market.invite_min_order', 'Wameed delivery app', 'number', 10000, 'Smallest order the invite gift works on');
        $settings->register('market.repeat', 'Wameed delivery app', 'boolean', true, 'Weekly orders: the same order comes on the days the customer picks');

        // A cancelled order gives its code back.
        Event::listen(ChannelOrderChanged::class, function (ChannelOrderChanged $event) {
            if ($event->state === 'cancelled' && $event->channel === MarketChannel::CODE) {
                MarketOrder::where('uuid', $event->uuid)->update(['coupon_id' => null]);
            }
            // Delivered, or paid at the register when the customer picks it up: whichever comes first counts, once.
            if (in_array($event->state, ['delivered', 'paid'], true) && $event->channel === MarketChannel::CODE) {
                $this->app->make(AppServices::class)->earn($event->uuid);
                $this->app->make(Invites::class)->reward($event->uuid);
            }
            if (in_array($event->state, ['delivered', 'paid'], true) && $event->channel === MarketChannel::CODE) {
                $this->app->make(Dues::class)->sale($event->uuid);
            }
            if ($event->channel === MarketChannel::CODE) {
                $this->app->make(Notices::class)->orderMoved($event->uuid, $event->state);
            }
        });

        // Problems customers reported show on the manager's phone.
        $this->app->make(Hooks::class)->add('manager.sections', function ($user) {
            $open = $user?->hasPermission('market.manage') ? Problem::with('account')->where('state', '!=', 'solved')->oldest('id')->limit(8)->get() : collect();

            return $open->isEmpty() ? [] : [['key' => 'market_problems', 'kind' => 'rows', 'order' => 45, 'title' => __('Problems customers reported'), 'empty' => '',
                'rows' => $open->map(fn (Problem $p) => ['label' => $p->account?->name ?? '—', 'hint' => trim(($p->note ?? '').' · '.$p->created_at->diffForHumans(), ' ·'), 'value' => null, 'tone' => 'danger'])->all()]];
        }, priority: 45);

        // So does what sellers want to show.
        $this->app->make(Hooks::class)->add('manager.sections', function ($user) {
            $waiting = $user?->hasPermission('market.manage') ? Change::with('store:id,name')->where('state', 'pending')->selectRaw('store_id, count(*) as n')->groupBy('store_id')->limit(8)->get() : collect();

            return $waiting->isEmpty() ? [] : [['key' => 'market_sellers', 'kind' => 'rows', 'order' => 46, 'title' => __('Sellers waiting for your approval'), 'empty' => '',
                'rows' => $waiting->map(fn (Change $c) => ['label' => $c->store?->name ?? '—', 'hint' => null, 'value' => (string) $c->n, 'tone' => 'warning'])->all()]];
        }, priority: 46);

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

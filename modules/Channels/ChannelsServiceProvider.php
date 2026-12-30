<?php

namespace Modules\Channels;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use App\Core\Settings\SettingsRegistry;
use App\Models\Setting;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Events\ProductAvailabilityChanged;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Events\ChannelOrderChanged;
use Modules\Channels\Listeners\ChannelOrderPaid;
use Modules\Channels\Listeners\KitchenFinished;
use Modules\Channels\Listeners\NotifyChannels;
use Modules\Channels\Models\Channel;
use Modules\Channels\Models\ChannelOrder;
use Modules\Channels\Services\ChannelAgreedPrices;
use Modules\Channels\Services\ChannelOrderBook;
use Modules\Orders\Contracts\AgreedPrices;
use Modules\Orders\Events\KitchenOrderReady;
use Modules\Orders\Events\OrderPaid;

class ChannelsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Channels';
    }

    public function register(): void
    {
        $this->app->singleton(AgreedPrices::class, ChannelAgreedPrices::class);
        $this->app->singleton(ChannelOrderBook::class);
        $this->app->singleton(ChannelOrders::class, fn ($app) => $app->make(ChannelOrderBook::class));
    }

    protected function bootModule(): void
    {
        $settings = $this->app->make(SettingsRegistry::class);
        $settings->register('channels.delivery_fee_sku', 'Channels', 'text', 'DELIVERY', 'SKU of the delivery fee product');
        $settings->register('channels.slot_minutes', 'Channels', 'number', 15, 'Time slot for order limits (minutes)');
        $settings->register('channels.kitchen_max', 'Channels', 'number', 0, 'Most app orders per time slot, all apps together (0 = no limit)');
        $settings->register('channels.poll_seconds', 'Channels', 'number', 20, 'Check for new delivery orders every (seconds)');

        Event::listen(OrderPaid::class, ChannelOrderPaid::class);
        Event::listen(KitchenOrderReady::class, KitchenFinished::class);
        Event::listen(ProductAvailabilityChanged::class, NotifyChannels::class);
        Event::listen(ChannelOrderChanged::class, NotifyChannels::class);

        $hooks = $this->app->make(Hooks::class);
        // The cashier screen shows the delivery board to those who handle it.
        $hooks->add('pos.bootstrap', function (array $props, $user) {
            if ($user?->hasPermission('channels.handle')) {
                $props['channels'] = [
                    'list' => Channel::where('is_active', true)->orderBy('id')->get()->map->toPos()->values()->all(),
                    'poll_seconds' => max(10, (int) Setting::get('channels.poll_seconds', 20)),
                ];
            }

            return $props;
        });
        $hooks->add('dashboard.cards', function ($user) {
            $open = ChannelOrder::open()->count();

            return $open ? [['key' => 'channel_orders', 'label' => __('Open delivery orders'), 'icon' => 'bike', 'tone' => 'warning', 'value' => (string) $open]] : [];
        }, priority: 50);
        $hooks->add('manager.sections', function ($user) {
            if (! $user?->hasPermission('channels.handle')) {
                return [];
            }
            $states = ['new' => __('New'), 'accepted' => __('In the kitchen'), 'ready' => __('Ready'), 'out' => __('On the way'), 'delivered' => __('Delivered')];
            $rows = ChannelOrder::open()->with('channel:id,name')->oldest()->limit(10)->get()->map(fn (ChannelOrder $o) => [
                'label' => $o->channel->name.' · '.$o->number, 'hint' => ($states[$o->state] ?? $o->state).' · '.$o->created_at->diffForHumans(),
                'value' => $o->total, 'money' => true, 'tone' => $o->state === 'new' ? 'warning' : null,
            ])->all();

            return [['key' => 'delivery', 'kind' => 'rows', 'order' => 50, 'title' => __('Open delivery orders'), 'empty' => __('No open delivery orders.'), 'rows' => $rows]];
        }, priority: 50);
    }
}

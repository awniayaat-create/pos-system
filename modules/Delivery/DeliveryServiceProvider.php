<?php

namespace Modules\Delivery;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;
use Modules\Channels\Events\ChannelOrderChanged;
use Modules\Delivery\Services\Dispatcher;

class DeliveryServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Delivery';
    }

    protected function bootModule(): void
    {
        // Marked delivered on the cashier's board: the driver's trip ends too.
        Event::listen(ChannelOrderChanged::class, function (ChannelOrderChanged $event) {
            if ($event->state === 'delivered') {
                $this->app->make(Dispatcher::class)->markRun($event->uuid);
            }
        });

        // The cashier's delivery board can hand orders to the shop's drivers.
        $this->app->make(Hooks::class)->add('pos.bootstrap', function (array $props, $user) {
            if (isset($props['channels']) && $user?->hasPermission('delivery.dispatch')) {
                $props['delivery'] = ['drivers' => array_map(fn ($d) => ['id' => $d['id'], 'name' => $d['name'], 'out' => $d['out']], $this->app->make(Dispatcher::class)->board())];
            }

            return $props;
        });
    }
}

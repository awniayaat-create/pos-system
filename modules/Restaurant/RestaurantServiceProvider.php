<?php

namespace Modules\Restaurant;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;
use Modules\Orders\Contracts\ProductOptions;
use Modules\Orders\Events\OrderPaid;
use Modules\Restaurant\Listeners\CloseTicketOnPayment;
use Modules\Restaurant\Services\EloquentProductOptions;
use Modules\Restaurant\Services\RestaurantCatalog;

class RestaurantServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Restaurant';
    }

    public function register(): void
    {
        $this->app->singleton(ProductOptions::class, EloquentProductOptions::class);
    }

    protected function bootModule(): void
    {
        Event::listen(OrderPaid::class, CloseTicketOnPayment::class);

        // The cashier screen gets the floors, kitchen stations and product options.
        $this->app->make(Hooks::class)->add('pos.bootstrap', function (array $props, $user) {
            $props['restaurant'] = $this->app->make(RestaurantCatalog::class)->forRegister((int) $props['config']['id']);

            return $props;
        });
    }
}

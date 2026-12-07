<?php

namespace Modules\Serials;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;
use Modules\Orders\Events\OrderPaid;
use Modules\Serials\Listeners\TrackSoldSerials;
use Modules\Serials\Models\SerialProduct;

class SerialsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Serials';
    }

    protected function bootModule(): void
    {
        Event::listen(OrderPaid::class, TrackSoldSerials::class);

        // The cashier screen asks for a serial on these products, also offline.
        $this->app->make(Hooks::class)->add('pos.bootstrap', function (array $props) {
            $props['serial_products'] = (object) SerialProduct::pluck('warranty_months', 'product_id')->all();

            return $props;
        });
    }
}

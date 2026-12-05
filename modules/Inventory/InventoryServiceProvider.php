<?php

namespace Modules\Inventory;

use App\Core\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;
use Modules\Inventory\Listeners\MoveStockForOrder;
use Modules\Orders\Events\OrderPaid;

class InventoryServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Inventory';
    }

    protected function bootModule(): void
    {
        Event::listen(OrderPaid::class, MoveStockForOrder::class);
    }
}

<?php

namespace Modules\Inventory;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;
use Modules\Inventory\Contracts\StockComponents;
use Modules\Inventory\Contracts\StockLevels;
use Modules\Inventory\Contracts\StockOperations;
use Modules\Inventory\Listeners\MoveStockForOrder;
use Modules\Inventory\Services\LedgerStockOperations;
use Modules\Inventory\Services\LowStock;
use Modules\Inventory\Services\NoStockComponents;
use Modules\Inventory\Services\QuantStockLevels;
use Modules\Orders\Events\OrderPaid;

class InventoryServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Inventory';
    }

    public function register(): void
    {
        $this->app->singleton(StockLevels::class, QuantStockLevels::class);
        $this->app->singleton(StockOperations::class, LedgerStockOperations::class);
        // The Recipes module replaces this: dishes take their ingredients.
        $this->app->singletonIf(StockComponents::class, NoStockComponents::class);
    }

    protected function bootModule(): void
    {
        Event::listen(OrderPaid::class, MoveStockForOrder::class);

        $this->app->make(Hooks::class)->add('dashboard.cards', function ($user) {
            if (! $user?->hasPermission('stock.view')) {
                return [];
            }
            $low = count($this->app->make(LowStock::class)->forLocation());

            return [['key' => 'low_stock', 'label' => __('Low stock'), 'value' => (string) $low, 'icon' => 'triangle-alert', 'tone' => $low ? 'danger' : 'success',
                'hint' => $low ? __('Products to order') : __('All products above their reorder level')]];
        }, priority: 40);
    }
}

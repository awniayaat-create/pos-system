<?php

namespace Modules\Inventory;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use App\Core\Settings\SettingsRegistry;
use App\Models\Setting;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Contracts\StockComponents;
use Modules\Inventory\Contracts\StockLevels;
use Modules\Inventory\Contracts\StockOperations;
use Modules\Inventory\Listeners\MoveStockForOrder;
use Modules\Inventory\Services\LedgerStockOperations;
use Modules\Inventory\Services\LowStock;
use Modules\Inventory\Services\NoStockComponents;
use Modules\Inventory\Services\QuantStockLevels;
use Modules\Inventory\Services\StockLots;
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
        $this->app->make(SettingsRegistry::class)->register('inventory.expiry_days', 'Inventory', 'number', 30, 'Warn about lots expiring within (days)');

        $this->app->make(Hooks::class)->add('dashboard.cards', function ($user) {
            if (! $user?->hasPermission('stock.view')) {
                return [];
            }
            $low = count($this->app->make(LowStock::class)->forLocation());

            return [['key' => 'low_stock', 'label' => __('Low stock'), 'value' => (string) $low, 'icon' => 'triangle-alert', 'tone' => $low ? 'danger' : 'success',
                'hint' => $low ? __('Products to order') : __('All products above their reorder level')]];
        }, priority: 40);

        $this->app->make(Hooks::class)->add('dashboard.cards', function ($user) {
            if (! $user?->hasPermission('stock.view')) {
                return [];
            }
            $c = $this->app->make(StockLots::class)->counts(max(1, (int) Setting::get('inventory.expiry_days', 30)));
            if (! $c['expired'] && ! $c['soon']) {
                return [];
            }

            return [['key' => 'expiring', 'label' => __('Expiring soon'), 'value' => (string) ($c['expired'] + $c['soon']), 'icon' => 'calendar-x', 'tone' => $c['expired'] ? 'danger' : 'warning',
                'hint' => $c['expired'] ? __(':count lots already expired', ['count' => $c['expired']]) : __('Lots to sell first')]];
        }, priority: 41);

        $this->app->make(Hooks::class)->add('manager.sections', function ($user) {
            if (! $user?->hasPermission('stock.view')) {
                return [];
            }
            $needs = $this->app->make(StockOperations::class)->reorderNeeds();
            $names = $this->app->make(ProductCatalog::class)->findMany(array_column($needs, 'product_id'));

            return [['key' => 'low_stock', 'kind' => 'rows', 'order' => 60, 'title' => __('Low stock'), 'empty' => __('All products above their reorder level'),
                'rows' => array_map(fn ($n) => ['label' => $names[$n['product_id']]?->name ?? '#'.$n['product_id'], 'hint' => __('On hand').' '.(float) $n['on_hand'],
                    'value' => (float) $n['to_order'], 'money' => false, 'tone' => 'danger'], array_slice($needs, 0, 8))]];
        }, priority: 60);
    }
}

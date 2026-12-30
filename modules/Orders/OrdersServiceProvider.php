<?php

namespace Modules\Orders;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use App\Core\Settings\SettingsRegistry;
use Modules\Orders\Contracts\AgreedPrices;
use Modules\Orders\Contracts\ComboMenus;
use Modules\Orders\Contracts\CustomerAccounts;
use Modules\Orders\Contracts\KitchenQueue;
use Modules\Orders\Contracts\OrderHistory;
use Modules\Orders\Contracts\OrderPricing;
use Modules\Orders\Contracts\OrderReceipts;
use Modules\Orders\Contracts\ProductOptions;
use Modules\Orders\Contracts\PromotionPolicy;
use Modules\Orders\Contracts\StoredValue;
use Modules\Orders\Services\DashboardCards;
use Modules\Orders\Services\EloquentOrderHistory;
use Modules\Orders\Services\NoAgreedPrices;
use Modules\Orders\Services\NoComboMenus;
use Modules\Orders\Services\NoCustomerAccounts;
use Modules\Orders\Services\NoKitchenQueue;
use Modules\Orders\Services\NoOrderPricing;
use Modules\Orders\Services\NoProductOptions;
use Modules\Orders\Services\NoPromotions;
use Modules\Orders\Services\NoStoredValue;
use Modules\Orders\Services\OrderSessionSales;
use Modules\Orders\Services\PresentedOrderReceipts;
use Modules\Sessions\Contracts\SessionSalesProvider;

class OrdersServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Orders';
    }

    public function register(): void
    {
        $this->app->singleton(SessionSalesProvider::class, OrderSessionSales::class);
        $this->app->singleton(OrderHistory::class, EloquentOrderHistory::class);
        $this->app->singleton(OrderReceipts::class, PresentedOrderReceipts::class);
        // The Customers module replaces this with real accounts.
        $this->app->singletonIf(CustomerAccounts::class, NoCustomerAccounts::class);
        $this->app->singletonIf(PromotionPolicy::class, NoPromotions::class);
        $this->app->singletonIf(AgreedPrices::class, NoAgreedPrices::class);
        $this->app->singletonIf(ProductOptions::class, NoProductOptions::class);
        $this->app->singletonIf(KitchenQueue::class, NoKitchenQueue::class);
        $this->app->singletonIf(StoredValue::class, NoStoredValue::class);
        $this->app->singletonIf(OrderPricing::class, NoOrderPricing::class);
        $this->app->singletonIf(ComboMenus::class, NoComboMenus::class);
    }

    protected function bootModule(): void
    {
        $this->app->make(Hooks::class)->add('dashboard.cards', DashboardCards::class, priority: 10);
        $this->app->make(SettingsRegistry::class)->register('orders.tips', 'Sales', 'boolean', true, 'Cashiers can take tips');
    }
}

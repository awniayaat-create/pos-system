<?php

namespace Modules\Orders;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use Modules\Orders\Contracts\CustomerAccounts;
use Modules\Orders\Services\DashboardCards;
use Modules\Orders\Services\NoCustomerAccounts;
use Modules\Orders\Services\OrderSessionSales;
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
        // The Customers module replaces this with real accounts.
        $this->app->singletonIf(CustomerAccounts::class, NoCustomerAccounts::class);
    }

    protected function bootModule(): void
    {
        $this->app->make(Hooks::class)->add('dashboard.cards', DashboardCards::class, priority: 10);
    }
}

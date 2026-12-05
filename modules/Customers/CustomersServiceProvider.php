<?php

namespace Modules\Customers;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use App\Core\Money\Money;
use Illuminate\Support\Facades\Event;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Customers\Contracts\CustomerStatements;
use Modules\Customers\Listeners\PostCreditSales;
use Modules\Customers\Models\Customer;
use Modules\Customers\Services\EloquentCustomerAccounts;
use Modules\Customers\Services\EloquentCustomerDirectory;
use Modules\Customers\Services\LedgerStatements;
use Modules\Orders\Contracts\CustomerAccounts;
use Modules\Orders\Events\OrderPaid;

class CustomersServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Customers';
    }

    public function register(): void
    {
        $this->app->singleton(CustomerAccounts::class, EloquentCustomerAccounts::class);
        $this->app->singleton(CustomerDirectory::class, EloquentCustomerDirectory::class);
        $this->app->singleton(CustomerStatements::class, LedgerStatements::class);
    }

    protected function bootModule(): void
    {
        Event::listen(OrderPaid::class, PostCreditSales::class);

        $this->app->make(Hooks::class)->add('dashboard.cards', function ($user) {
            if (! $user?->hasPermission('customers.view')) {
                return [];
            }
            $debtors = Customer::where('balance', '>', 0);

            return [[
                'key' => 'customers_receivable', 'label' => __('Owed by customers'), 'value' => Money::format((int) (clone $debtors)->sum('balance')),
                'icon' => 'hand-coins', 'tone' => 'warning', 'hint' => __(':count customers', ['count' => (clone $debtors)->count()]),
            ]];
        }, priority: 30);
    }
}

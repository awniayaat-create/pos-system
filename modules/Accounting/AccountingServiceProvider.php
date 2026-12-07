<?php

namespace Modules\Accounting;

use App\Core\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;
use Modules\Accounting\Contracts\Ledger;
use Modules\Accounting\Listeners\PostCustomerPayment;
use Modules\Accounting\Listeners\PostOrder;
use Modules\Accounting\Listeners\PostSupplierBill;
use Modules\Accounting\Services\EloquentLedger;
use Modules\Customers\Events\CustomerPaid;
use Modules\Orders\Events\OrderPaid;
use Modules\Purchasing\Events\SupplierBillRecorded;
use Modules\Purchasing\Events\SupplierPaid;

class AccountingServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Accounting';
    }

    public function register(): void
    {
        $this->app->bind(Ledger::class, EloquentLedger::class);
    }

    protected function bootModule(): void
    {
        Event::listen(OrderPaid::class, PostOrder::class);
        Event::listen(CustomerPaid::class, PostCustomerPayment::class);
        Event::listen(SupplierBillRecorded::class, PostSupplierBill::class);
        Event::listen(SupplierPaid::class, PostSupplierBill::class);
    }
}

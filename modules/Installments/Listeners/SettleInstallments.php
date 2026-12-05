<?php

namespace Modules\Installments\Listeners;

use Modules\Customers\Events\CustomerPaid;
use Modules\Installments\Services\InstallmentPlans;

class SettleInstallments
{
    public function __construct(private InstallmentPlans $plans) {}

    public function handle(CustomerPaid $event): void
    {
        $this->plans->settle($event->customerId, $event->amount);
    }
}

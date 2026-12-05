<?php

namespace Modules\Payments;

use App\Core\Modules\ModuleServiceProvider;
use Modules\Payments\Contracts\PaymentMethods;
use Modules\Payments\Services\EloquentPaymentMethods;

class PaymentsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Payments';
    }

    public function register(): void
    {
        $this->app->singleton(PaymentMethods::class, EloquentPaymentMethods::class);
    }
}

<?php

namespace Modules\Invoices;

use App\Core\Modules\ModuleServiceProvider;

class InvoicesServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Invoices';
    }

    protected function bootModule(): void {}
}

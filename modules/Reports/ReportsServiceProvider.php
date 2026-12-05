<?php

namespace Modules\Reports;

use App\Core\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;
use Modules\Orders\Events\OrderPaid;
use Modules\Reports\Console\RebuildReports;
use Modules\Reports\Listeners\RecordSale;

class ReportsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Reports';
    }

    protected function bootModule(): void
    {
        Event::listen(OrderPaid::class, RecordSale::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RebuildReports::class]);
        }
    }
}

<?php

namespace Modules\BranchSync;

use App\Core\Modules\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Modules\BranchSync\Console\SyncWithHeadOffice;
use Modules\BranchSync\Listeners\QueueForHeadOffice;
use Modules\Orders\Events\OrderPaid;

class BranchSyncServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'BranchSync';
    }

    protected function bootModule(): void
    {
        Event::listen(OrderPaid::class, QueueForHeadOffice::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SyncWithHeadOffice::class]);
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('branch:sync')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
            });
        }
    }
}

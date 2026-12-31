<?php

namespace Modules\WameedLink;

use App\Core\Modules\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Modules\Channels\Events\ChannelOrderChanged;
use Modules\WameedLink\Console\SyncWameed;
use Modules\WameedLink\Listeners\TellWameed;
use Modules\WameedLink\Support\Link;

class WameedLinkServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'WameedLink';
    }

    protected function bootModule(): void
    {
        Event::listen(ChannelOrderChanged::class, TellWameed::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SyncWameed::class]);
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                // A customer waits for an answer: orders are asked for four times a minute.
                $schedule->command('wameed:sync')->everyFifteenSeconds()->when(fn () => Link::current() !== null)->withoutOverlapping(5)->runInBackground();
            });
        }
    }
}

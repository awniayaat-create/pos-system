<?php

namespace Modules\Messaging;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Messaging\Console\RemindDebts;
use Modules\Messaging\Contracts\MessageSender;
use Modules\Messaging\Services\Messenger;
use Modules\Messaging\Support\MessagingSettings;

class MessagingServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Messaging';
    }

    public function register(): void
    {
        $this->app->singleton(MessageSender::class, Messenger::class);
    }

    protected function bootModule(): void
    {
        // The till builds receipt messages itself (it may be offline): it needs the text and the link's base.
        $this->app->make(Hooks::class)->add('pos.bootstrap', function (array $props) {
            $settings = MessagingSettings::current();
            $props['messaging'] = [
                'cloud' => $this->app->make(Messenger::class)->automatic(),
                'receipt_text' => $settings->receiptText,
                'shop' => $this->app->make(Messenger::class)->shop(),
                'receipt_base' => url('r'),
            ];

            return $props;
        });

        if ($this->app->runningInConsole()) {
            $this->commands([RemindDebts::class]);
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('messaging:remind-debts')->dailyAt('11:00')->timezone(config('pos.timezone'))->withoutOverlapping();
            });
        }
    }
}

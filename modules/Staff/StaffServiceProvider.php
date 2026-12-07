<?php

namespace Modules\Staff;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;
use Modules\Orders\Events\OrderPaid;
use Modules\Staff\Listeners\RecordCommission;

class StaffServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Staff';
    }

    protected function bootModule(): void
    {
        Event::listen(OrderPaid::class, RecordCommission::class);

        // The cashier screen gets a clock in / out button.
        $this->app->make(Hooks::class)->add('pos.bootstrap', function (array $props) {
            $props['attendance'] = ['clock_url' => route('pos.attendance.clock')];

            return $props;
        });
    }
}

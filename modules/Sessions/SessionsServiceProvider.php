<?php

namespace Modules\Sessions;

use App\Core\Modules\ModuleServiceProvider;
use App\Core\Settings\SettingsRegistry;
use Modules\Sessions\Contracts\PosSessions;
use Modules\Sessions\Contracts\SessionSalesProvider;
use Modules\Sessions\Services\EloquentPosSessions;
use Modules\Sessions\Services\NoSales;

class SessionsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Sessions';
    }

    public function register(): void
    {
        $this->app->singleton(PosSessions::class, EloquentPosSessions::class);
        // The Orders module replaces this with the real sales of a session.
        $this->app->singletonIf(SessionSalesProvider::class, NoSales::class);
    }

    protected function bootModule(): void
    {
        $settings = $this->app->make(SettingsRegistry::class);
        $settings->register('sessions.max_difference', 'Sales', 'number', 0, 'Cash difference allowed without a reason');
        $settings->register('sessions.denominations', 'Sales', 'text', '250,500,1000,5000,10000,25000,50000', 'Banknotes for counting the drawer');
    }
}

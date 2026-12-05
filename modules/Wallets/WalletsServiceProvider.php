<?php

namespace Modules\Wallets;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use Modules\Wallets\Services\ZainCash;

class WalletsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Wallets';
    }

    public function register(): void
    {
        $this->app->singleton(ZainCash::class);
    }

    protected function bootModule(): void
    {
        // The till shows the shop's QR (works offline) and, with ZainCash set up, asks the gateway for the payment.
        $this->app->make(Hooks::class)->add('pos.bootstrap', function (array $props) {
            $props['wallets'] = ['zaincash' => $this->app->make(ZainCash::class)->configured()];

            return $props;
        });
    }
}

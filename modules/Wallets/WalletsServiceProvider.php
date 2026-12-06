<?php

namespace Modules\Wallets;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use Modules\Wallets\Services\Gateways;

class WalletsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Wallets';
    }

    public function register(): void
    {
        $this->app->singleton(Gateways::class);
    }

    protected function bootModule(): void
    {
        // The till shows the shop's QR (works offline) and, with ZainCash or Qi Card set up, asks the gateway for the payment.
        $this->app->make(Hooks::class)->add('pos.bootstrap', function (array $props) {
            $props['wallets'] = $this->app->make(Gateways::class)->available();

            return $props;
        });
    }
}

<?php

namespace Modules\Currencies;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use App\Core\Money\Money;
use App\Core\Settings\SettingsRegistry;
use App\Models\Setting;
use Modules\Currencies\Services\ExchangeRates;

class CurrenciesServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Currencies';
    }

    protected function bootModule(): void
    {
        $settings = $this->app->make(SettingsRegistry::class);
        $settings->register('currencies.round_to', 'Currencies', 'number', 250, 'Round prices in dollars to (local currency)');
        $settings->register('currencies.show_total', 'Currencies', 'boolean', true, 'Show the order total in dollars at the cashier');

        $hooks = $this->app->make(Hooks::class);
        // The cashier screen keeps the rates for offline sales; a new rate reaches it with the next screen load.
        $hooks->add('pos.bootstrap', function (array $props) {
            $props['currencies'] = [
                'rates' => (object) $this->app->make(ExchangeRates::class)->current(),
                'specs' => config('pos.foreign_currencies'),
                'show_total' => (bool) Setting::get('currencies.show_total', true),
            ];

            return $props;
        });
        // Dollar prices on labels, at today's rate.
        $hooks->add('labels.bootstrap', function (array $props) {
            $rate = $this->app->make(ExchangeRates::class)->rate('USD');
            $props['usd'] = $rate ? ['rate' => $rate, 'decimals' => config('pos.foreign_currencies.USD.decimals', 2)] : null;

            return $props;
        });
        $hooks->add('dashboard.cards', function ($user) {
            $rate = $this->app->make(ExchangeRates::class)->rate('USD');

            return $rate ? [['key' => 'usd_rate', 'label' => __('Dollar rate'), 'icon' => 'dollar-sign', 'tone' => 'info', 'value' => number_format((float) $rate, 0).' '.__(Money::currency())]] : [];
        }, priority: 45);
    }
}

<?php

namespace Modules\Pricing;

use App\Core\Modules\ModuleServiceProvider;
use App\Core\Settings\SettingsRegistry;
use Modules\Pricing\Contracts\PriceCalculator;
use Modules\Pricing\Services\StandardPriceCalculator;

class PricingServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Pricing';
    }

    public function register(): void
    {
        $this->app->singleton(PriceCalculator::class, StandardPriceCalculator::class);
    }

    protected function bootModule(): void
    {
        $settings = $this->app->make(SettingsRegistry::class);
        $settings->register('pricing.max_discount_percent', 'Sales', 'number', 20, 'Highest discount without manager approval (%)');
        $settings->register('pricing.cash_rounding', 'Sales', 'number', (int) config('pos.cash_rounding', 0), 'Round cash totals to (e.g. 250)');
        $settings->register('pricing.rounding_mode', 'Sales', 'select', (string) config('pos.rounding_mode', 'nearest'), 'Round totals', [
            'nearest' => 'To the nearest step',
            'down' => 'Down (in the customer\'s favour)',
            'up' => 'Up',
        ]);
    }
}

<?php

namespace Modules\Loyalty;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use App\Core\Money\Money;
use App\Core\Settings\SettingsRegistry;
use Illuminate\Support\Facades\Event;
use Modules\Loyalty\Listeners\EarnPoints;
use Modules\Loyalty\Models\GiftCard;
use Modules\Loyalty\Services\LoyaltyStoredValue;
use Modules\Loyalty\Services\PointsLedger;
use Modules\Loyalty\Support\LoyaltyRules;
use Modules\Orders\Contracts\StoredValue;
use Modules\Orders\Events\OrderPaid;

class LoyaltyServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Loyalty';
    }

    public function register(): void
    {
        $this->app->singleton(StoredValue::class, LoyaltyStoredValue::class);
    }

    protected function bootModule(): void
    {
        $settings = $this->app->make(SettingsRegistry::class);
        $settings->register('loyalty.enabled', 'Loyalty', 'boolean', true, 'Customers earn points');
        $settings->register('loyalty.earn_per', 'Loyalty', 'number', 1000, 'Amount spent for one point');
        $settings->register('loyalty.point_value', 'Loyalty', 'number', 10, 'What one point pays');
        $settings->register('loyalty.min_redeem', 'Loyalty', 'number', 100, 'Fewest points spent at once');

        Event::listen(OrderPaid::class, EarnPoints::class);

        $hooks = $this->app->make(Hooks::class);
        // The cashier screen gets the rules and every customer's points (kept for offline use).
        $hooks->add('pos.bootstrap', function (array $props, $user) {
            $props['loyalty'] = LoyaltyRules::current()->toPos() + ['points' => (object) $this->app->make(PointsLedger::class)->balances()];

            return $props;
        });
        $hooks->add('dashboard.cards', function ($user) {
            if (! $user?->hasPermission('loyalty.view')) {
                return [];
            }

            return [[
                'key' => 'giftcards_outstanding', 'label' => __('Gift cards not spent'), 'icon' => 'gift', 'tone' => 'info',
                'value' => Money::format((int) GiftCard::where('is_active', true)->where('balance', '>', 0)->sum('balance')),
            ]];
        }, priority: 40);
    }
}

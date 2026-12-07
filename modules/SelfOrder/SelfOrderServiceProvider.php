<?php

namespace Modules\SelfOrder;

use App\Core\Modules\ModuleServiceProvider;
use App\Core\Settings\SettingsRegistry;

class SelfOrderServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'SelfOrder';
    }

    protected function bootModule(): void
    {
        $settings = $this->app->make(SettingsRegistry::class);
        $settings->register('self_order.enabled', 'Self-ordering', 'boolean', true, 'Customers can order from the QR menu and kiosks');
        $settings->register('self_order.show_prices', 'Self-ordering', 'boolean', true, 'Show prices on the QR menu');
        $settings->register('self_order.after_text', 'Self-ordering', 'text', 'طلبك وصل للكاشير. الدفع عند الكاشير أو للويتر.', 'Message after a customer orders');
    }
}

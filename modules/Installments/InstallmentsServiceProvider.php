<?php

namespace Modules\Installments;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use App\Core\Money\Money;
use Illuminate\Support\Facades\Event;
use Modules\Customers\Events\CustomerPaid;
use Modules\Installments\Listeners\SettleInstallments;
use Modules\Installments\Services\InstallmentPlans;

class InstallmentsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Installments';
    }

    protected function bootModule(): void
    {
        Event::listen(CustomerPaid::class, SettleInstallments::class);

        $this->app->make(Hooks::class)->add('dashboard.cards', function ($user) {
            if (! $user?->hasPermission('installments.view')) {
                return [];
            }
            $late = $this->app->make(InstallmentPlans::class)->overdue();

            return [[
                'key' => 'installments_overdue', 'label' => __('Overdue installments'), 'icon' => 'calendar-days',
                'tone' => $late['count'] ? 'danger' : 'success', 'value' => Money::format($late['amount']),
                'hint' => $late['count'] ? __(':n installments past their date', ['n' => $late['count']]) : __('Nothing late'),
            ]];
        }, priority: 45);
    }
}

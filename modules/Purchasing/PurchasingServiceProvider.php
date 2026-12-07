<?php

namespace Modules\Purchasing;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use App\Core\Money\Money;
use App\Core\Settings\SettingsRegistry;
use Modules\Inventory\Contracts\StockOperations;
use Modules\Purchasing\Models\SupplierBill;
use Modules\Purchasing\Services\PurchaseBook;

class PurchasingServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Purchasing';
    }

    public function register(): void
    {
        $this->app->singleton(PurchaseBook::class);
    }

    protected function bootModule(): void
    {
        $this->app->make(SettingsRegistry::class)->register('purchasing.payment_days', 'Purchasing', 'number', 30, 'Pay suppliers within (days)');

        $this->app->make(Hooks::class)->add('dashboard.cards', function ($user) {
            if (! $user?->hasPermission('purchases.view')) {
                return [];
            }
            $p = $this->app->make(PurchaseBook::class)->payables();
            if (! $p['owed']) {
                return [];
            }

            return [['key' => 'payables', 'label' => __('Owed to suppliers'), 'value' => Money::format($p['owed']), 'icon' => 'receipt-text',
                'tone' => $p['overdue'] ? 'danger' : 'neutral',
                'hint' => $p['overdue'] ? __(':amount overdue', ['amount' => Money::format($p['overdue'])]) : __(':amount due this week', ['amount' => Money::format($p['due_week'])])]];
        }, priority: 45);

        // The warehouse app can receive purchase orders by scanning.
        $this->app->make(Hooks::class)->add('stock_app.modes', fn (array $modes, $user) => $user?->hasPermission('purchases.manage')
            ? [...$modes, ['key' => 'purchases', 'orders' => route('stock-app.purchases'), 'receive' => route('stock-app.purchases.receive', ['order' => '__ID__'])]]
            : $modes);

        $this->app->make(Hooks::class)->add('manager.sections', function ($user) {
            if (! $user?->hasPermission('purchases.view')) {
                return [];
            }
            $today = now(config('pos.timezone'))->toDateString();
            $names = collect($this->app->make(StockOperations::class)->suppliers())->pluck('name', 'id');
            $rows = SupplierBill::open()->where('due_on', '<=', now(config('pos.timezone'))->addDays(7)->toDateString())->orderBy('due_on')->limit(8)->get()
                ->map(fn (SupplierBill $b) => ['label' => $names[$b->supplier_id] ?? '#'.$b->supplier_id, 'hint' => $b->number.' · '.$b->due_on->toDateString(),
                    'value' => $b->balance(), 'money' => true, 'tone' => $b->due_on->toDateString() < $today ? 'danger' : 'warning'])->all();

            return [['key' => 'bills_due', 'kind' => 'rows', 'order' => 70, 'title' => __('Bills due this week'), 'empty' => __('Nothing due this week.'), 'rows' => $rows]];
        }, priority: 70);
    }
}

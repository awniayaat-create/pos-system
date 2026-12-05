<?php

namespace Modules\Sessions;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use App\Core\Money\Money;
use App\Core\Settings\SettingsRegistry;
use Modules\Sessions\Contracts\PosSessions;
use Modules\Sessions\Contracts\SessionSalesProvider;
use Modules\Sessions\Models\PosSession;
use Modules\Sessions\Services\EloquentPosSessions;
use Modules\Sessions\Services\NoSales;
use Modules\Sessions\Services\SessionReport;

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
        // The manager's phone: drawers open now, with what should be in them; closing one from afar.
        $this->app->make(Hooks::class)->add('manager.sections', function ($user) {
            if (! $user?->hasPermission('sessions.view')) {
                return [];
            }
            $report = $this->app->make(SessionReport::class);
            $canClose = $user->hasPermission('pos.close_session') && $user->hasPermission('sessions.force_close');
            $rows = PosSession::with(['config', 'opener:id,name'])->where('state', PosSession::OPENED)->orderBy('opened_at')->get()->map(function (PosSession $s) use ($report, $canClose) {
                $r = $report->build($s);

                return ['label' => $s->config->name.' · '.$s->name(), 'hint' => trim(($s->opener?->name ?? '').' · '.__('Sales').' '.Money::format((int) ($r['sales']['sales_total'] ?? 0)), ' ·'),
                    'value' => $r['cash']['expected'], 'money' => true, 'since' => $s->opened_at?->toIso8601String(),
                    'action' => $canClose ? ['kind' => 'close_session', 'session_id' => $s->id, 'expected' => $r['cash']['expected'], 'label' => __('Close')] : null];
            })->all();

            return [['key' => 'open_sessions', 'kind' => 'rows', 'order' => 40, 'title' => __('Open registers'), 'hint' => __('Cash that should be in the drawer'), 'empty' => __('No register is open.'), 'rows' => $rows]];
        }, priority: 20);

        $settings->register('sessions.denominations', 'Sales', 'text', '250,500,1000,5000,10000,25000,50000', 'Banknotes for counting the drawer');
    }
}

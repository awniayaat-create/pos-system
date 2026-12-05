<?php

namespace Modules\Reports;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Orders\Events\OrderPaid;
use Modules\Reports\Console\RebuildReports;
use Modules\Reports\Listeners\RecordSale;
use Modules\Reports\Services\SalesReport;

class ReportsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Reports';
    }

    protected function bootModule(): void
    {
        Event::listen(OrderPaid::class, RecordSale::class);

        // The manager's phone: today against yesterday at the same hour, the day by hour, best sellers.
        $this->app->make(Hooks::class)->add('manager.sections', function ($user) {
            if (! $user?->hasPermission('reports.view')) {
                return [];
            }
            $now = CarbonImmutable::now(config('pos.timezone', 'UTC'));
            $day = fn (CarbonImmutable $d) => DB::table('report_orders')->where('local_date', $d->toDateString())->where('local_hour', '<=', $now->hour)
                ->selectRaw('COALESCE(SUM(total),0) total, COALESCE(SUM(net),0) net, COALESCE(SUM(cost),0) cost, SUM(CASE WHEN is_refund = 0 THEN 1 ELSE 0 END) orders')->first();
            [$today, $yesterday] = [$day($now), $day($now->subDay())];
            $items = [
                ['label' => __('Sales'), 'value' => (int) $today->total, 'previous' => (int) $yesterday->total, 'money' => true],
                ['label' => __('Orders'), 'value' => (int) $today->orders, 'previous' => (int) $yesterday->orders, 'money' => false],
                ['label' => __('Average ticket'), 'value' => $today->orders ? intdiv((int) $today->total, (int) $today->orders) : 0,
                    'previous' => $yesterday->orders ? intdiv((int) $yesterday->total, (int) $yesterday->orders) : 0, 'money' => true],
            ];
            if ($user->hasPermission('reports.profit')) {
                $items[] = ['label' => __('Profit'), 'value' => (int) $today->net - (int) $today->cost, 'previous' => (int) $yesterday->net - (int) $yesterday->cost, 'money' => true];
            }
            $period = ['from' => $now->startOfDay(), 'to' => $now->startOfDay(), 'config' => null];
            $report = $this->app->make(SalesReport::class);

            return [
                ['key' => 'sales_today', 'kind' => 'compare', 'order' => 10, 'title' => __('Today so far'), 'hint' => __('Against yesterday at the same hour'), 'items' => $items],
                ['key' => 'sales_hours', 'kind' => 'hours', 'order' => 20, 'title' => __('Sales by hour'), 'hours' => array_slice($report->byHour($period), 0, $now->hour + 1)],
                ['key' => 'top_products', 'kind' => 'rows', 'order' => 30, 'title' => __('Best sellers today'), 'empty' => __('No sales yet today.'),
                    'rows' => array_map(fn ($p) => ['label' => $p['name'], 'hint' => $p['quantity'], 'value' => $p['total'], 'money' => true], $report->products($period, limit: 5))],
            ];
        }, priority: 10);

        if ($this->app->runningInConsole()) {
            $this->commands([RebuildReports::class]);
        }
    }
}

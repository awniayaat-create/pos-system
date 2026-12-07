<?php

namespace Modules\Reports\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Payments\Contracts\PaymentMethods;
use Modules\Sessions\Contracts\PosSessions;

/** Reads the report tables for a period (local dates, inclusive) and an optional register. */
class SalesReport
{
    public function __construct(
        private PaymentMethods $methods,
        private PosSessions $sessions,
        private ProductCatalog $catalog,
    ) {}

    /** @return array{from: CarbonImmutable, to: CarbonImmutable, config: ?int} */
    public static function period(?string $from, ?string $to, mixed $config): array
    {
        $today = CarbonImmutable::now(config('pos.timezone', 'UTC'))->startOfDay();
        $parse = fn (?string $d) => $d && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? CarbonImmutable::parse($d)->startOfDay() : null;
        $to = $parse($to) ?? $today;
        $from = $parse($from) ?? $to->subDays(29);
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) > 366) {
            $from = $to->subDays(366);
        }

        return ['from' => $from, 'to' => $to, 'config' => is_numeric($config) ? (int) $config : null];
    }

    private function scoped(string $table, array $period): Builder
    {
        return DB::table($table)
            ->whereBetween('local_date', [$period['from']->toDateString(), $period['to']->toDateString()])
            ->when($period['config'], fn ($q, $id) => $q->where('config_id', $id));
    }

    public function summary(array $period): array
    {
        $o = $this->scoped('report_orders', $period)->selectRaw(
            'COALESCE(SUM(total),0) total, COALESCE(SUM(net),0) net, COALESCE(SUM(tax),0) tax, COALESCE(SUM(discount),0) discount, COALESCE(SUM(cost),0) cost,
             COALESCE(SUM(service),0) service, COALESCE(SUM(tip),0) tip,
             SUM(CASE WHEN is_refund = 0 THEN 1 ELSE 0 END) orders, SUM(CASE WHEN is_refund = 1 THEN 1 ELSE 0 END) refunds,
             COALESCE(SUM(CASE WHEN is_refund = 0 THEN total ELSE 0 END),0) sales, COALESCE(SUM(CASE WHEN is_refund = 1 THEN total ELSE 0 END),0) refunded'
        )->first();

        $orders = (int) $o->orders;
        $net = (int) $o->net;
        $profit = $net + (int) $o->service - (int) $o->cost;

        return [
            'total' => (int) $o->total, 'net' => $net, 'tax' => (int) $o->tax, 'discount' => (int) $o->discount,
            'orders' => $orders, 'refunds' => (int) $o->refunds, 'refunded' => -(int) $o->refunded,
            'average' => $orders ? intdiv((int) $o->sales, $orders) : 0,
            'service' => (int) $o->service, 'tips' => (int) $o->tip,
            'cost' => (int) $o->cost, 'profit' => $profit,
            'margin' => $net !== 0 ? round($profit * 100 / $net, 1) : null,
        ];
    }

    /** One row per day in the period, zeros included, so the chart has no gaps. */
    public function byDay(array $period): array
    {
        $rows = $this->scoped('report_orders', $period)
            ->selectRaw('local_date, COALESCE(SUM(total),0) total, SUM(CASE WHEN is_refund = 0 THEN 1 ELSE 0 END) orders')
            ->groupBy('local_date')->get()->keyBy(fn ($r) => substr((string) $r->local_date, 0, 10));

        $days = [];
        foreach (CarbonPeriod::create($period['from'], $period['to']) as $day) {
            $key = $day->toDateString();
            $days[] = ['date' => $key, 'total' => (int) ($rows[$key]->total ?? 0), 'orders' => (int) ($rows[$key]->orders ?? 0)];
        }

        return $days;
    }

    public function byHour(array $period): array
    {
        $rows = $this->scoped('report_orders', $period)
            ->selectRaw('local_hour, COALESCE(SUM(total),0) total, SUM(CASE WHEN is_refund = 0 THEN 1 ELSE 0 END) orders')
            ->groupBy('local_hour')->get()->keyBy('local_hour');

        return array_map(fn ($h) => ['hour' => $h, 'total' => (int) ($rows[$h]->total ?? 0), 'orders' => (int) ($rows[$h]->orders ?? 0)], range(0, 23));
    }

    public function byPayment(array $period): array
    {
        $methods = $this->methods->all();

        return $this->scoped('report_sales_payments', $period)
            ->selectRaw('method_id, COALESCE(SUM(amount),0) amount, COUNT(DISTINCT order_id) orders')
            ->groupBy('method_id')->orderByDesc('amount')->get()
            ->map(fn ($r) => ['id' => (int) $r->method_id, 'name' => $methods[$r->method_id]->name ?? '#'.$r->method_id, 'amount' => (int) $r->amount, 'orders' => (int) $r->orders])
            ->all();
    }

    public function byUser(array $period): array
    {
        $rows = $this->grouped('user_id', $period);
        $names = User::whereIn('id', array_keys($rows))->pluck('name', 'id');

        return $this->named($rows, fn ($id) => $names[$id] ?? '#'.$id);
    }

    public function byRegister(array $period): array
    {
        $rows = $this->grouped('config_id', $period);
        $names = collect($this->sessions->registers(false))->mapWithKeys(fn ($r) => [$r['config']->id => $r['config']->name]);

        return $this->named($rows, fn ($id) => $names[$id] ?? '#'.$id);
    }

    public function byCategory(array $period): array
    {
        $names = $this->catalog->categoryNames();

        return $this->scoped('report_sales_lines', $period)
            ->selectRaw('category_id, COALESCE(SUM(net),0) net, COALESCE(SUM(total),0) total, COALESCE(SUM(cost),0) cost')
            ->groupBy('category_id')->orderByDesc('net')->get()
            ->map(fn ($r) => [
                'id' => $r->category_id ? (int) $r->category_id : null,
                'name' => $r->category_id ? ($names[$r->category_id] ?? '#'.$r->category_id) : null,
                'net' => (int) $r->net, 'total' => (int) $r->total, 'profit' => (int) $r->net - (int) $r->cost,
            ])->all();
    }

    /** Tax by rate: taxable base and tax collected, sales and refunds apart. "No tax" has a null id. */
    public function taxes(array $period): array
    {
        return $this->scoped('report_sales_taxes', $period)
            ->selectRaw('tax_id, MAX(tax_name) tax_name,
                COALESCE(SUM(CASE WHEN is_refund = 0 THEN base ELSE 0 END),0) sales_base, COALESCE(SUM(CASE WHEN is_refund = 0 THEN amount ELSE 0 END),0) sales_tax,
                COALESCE(SUM(CASE WHEN is_refund = 1 THEN base ELSE 0 END),0) refund_base, COALESCE(SUM(CASE WHEN is_refund = 1 THEN amount ELSE 0 END),0) refund_tax,
                COUNT(DISTINCT order_id) orders')
            ->groupBy('tax_id')->orderByRaw('tax_id IS NULL')->orderBy('tax_id')->get()
            ->map(fn ($r) => [
                'id' => $r->tax_id ? (int) $r->tax_id : null,
                'name' => $r->tax_id ? ($r->tax_name ?: '#'.$r->tax_id) : null,
                'orders' => (int) $r->orders,
                'sales_base' => (int) $r->sales_base, 'sales_tax' => (int) $r->sales_tax,
                'refund_base' => (int) $r->refund_base, 'refund_tax' => (int) $r->refund_tax,
                'base' => (int) $r->sales_base + (int) $r->refund_base, 'tax' => (int) $r->sales_tax + (int) $r->refund_tax,
            ])->all();
    }

    /** Net, tax and total per month of the period, for the accountant. */
    public function byMonth(array $period): array
    {
        $month = DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', local_date)" : "DATE_FORMAT(local_date, '%Y-%m')";

        return $this->scoped('report_orders', $period)
            ->selectRaw("$month month, COALESCE(SUM(net),0) net, COALESCE(SUM(tax),0) tax, COALESCE(SUM(total),0) total, COALESCE(SUM(discount),0) discount,
                SUM(CASE WHEN is_refund = 0 THEN 1 ELSE 0 END) orders, COALESCE(SUM(CASE WHEN is_refund = 1 THEN total ELSE 0 END),0) refunded")
            ->groupByRaw($month)->orderByRaw($month)->get()
            ->map(fn ($r) => ['month' => (string) $r->month, 'orders' => (int) $r->orders, 'net' => (int) $r->net, 'tax' => (int) $r->tax,
                'discount' => (int) $r->discount, 'refunded' => -(int) $r->refunded, 'total' => (int) $r->total])->all();
    }

    /** Net, tax and total per day (zeros included). */
    public function dailyTotals(array $period): array
    {
        $rows = $this->scoped('report_orders', $period)
            ->selectRaw('local_date, COALESCE(SUM(net),0) net, COALESCE(SUM(tax),0) tax, COALESCE(SUM(total),0) total, COALESCE(SUM(discount),0) discount,
                SUM(CASE WHEN is_refund = 0 THEN 1 ELSE 0 END) orders')
            ->groupBy('local_date')->get()->keyBy(fn ($r) => substr((string) $r->local_date, 0, 10));

        $days = [];
        foreach (CarbonPeriod::create($period['from'], $period['to']) as $day) {
            $r = $rows[$day->toDateString()] ?? null;
            $days[] = ['date' => $day->toDateString(), 'orders' => (int) ($r->orders ?? 0), 'net' => (int) ($r->net ?? 0),
                'discount' => (int) ($r->discount ?? 0), 'tax' => (int) ($r->tax ?? 0), 'total' => (int) ($r->total ?? 0)];
        }

        return $days;
    }

    /** Products sold in the period, best sellers first. */
    public function products(array $period, ?int $categoryId = null, string $search = '', ?int $limit = null): array
    {
        $names = $this->catalog->categoryNames();

        return $this->scoped('report_sales_lines', $period)
            ->when($categoryId, fn ($q, $id) => $q->where('category_id', $id))
            ->when($search !== '', fn ($q) => $q->where('product_name', 'like', '%'.$search.'%'))
            ->selectRaw('product_id, MAX(product_name) name, MAX(category_id) category_id, SUM(quantity) quantity,
                COALESCE(SUM(gross),0) gross, COALESCE(SUM(discount),0) discount, COALESCE(SUM(net),0) net,
                COALESCE(SUM(tax),0) tax, COALESCE(SUM(total),0) total, COALESCE(SUM(cost),0) cost,
                COALESCE(SUM(CASE WHEN is_refund = 1 THEN -quantity ELSE 0 END),0) returned')
            ->groupBy('product_id')->orderByDesc('net')
            ->when($limit, fn ($q, $n) => $q->limit($n))
            ->get()
            ->map(function ($r) use ($names) {
                $net = (int) $r->net;
                $profit = $net - (int) $r->cost;

                return [
                    'product_id' => (int) $r->product_id, 'name' => $r->name,
                    'category' => $r->category_id ? ($names[$r->category_id] ?? null) : null,
                    'quantity' => rtrim(rtrim(number_format((float) $r->quantity, 3, '.', ''), '0'), '.'),
                    'returned' => rtrim(rtrim(number_format((float) $r->returned, 3, '.', ''), '0'), '.'),
                    'gross' => (int) $r->gross, 'discount' => (int) $r->discount, 'net' => $net, 'tax' => (int) $r->tax,
                    'total' => (int) $r->total, 'cost' => (int) $r->cost, 'profit' => $profit,
                    'margin' => $net !== 0 ? round($profit * 100 / $net, 1) : null,
                ];
            })->all();
    }

    /** Registers to filter by. */
    public function registers(): array
    {
        return collect($this->sessions->registers(false))->map(fn ($r) => ['value' => $r['config']->id, 'label' => $r['config']->name])->values()->all();
    }

    private function grouped(string $column, array $period): array
    {
        return $this->scoped('report_orders', $period)
            ->selectRaw("{$column} id, COALESCE(SUM(total),0) total, SUM(CASE WHEN is_refund = 0 THEN 1 ELSE 0 END) orders, COALESCE(SUM(net),0) net, COALESCE(SUM(cost),0) cost")
            ->groupBy($column)->orderByDesc('total')->get()->keyBy('id')->all();
    }

    private function named(array $rows, callable $name): array
    {
        return array_values(array_map(fn ($r) => [
            'id' => (int) $r->id, 'name' => $name($r->id), 'orders' => (int) $r->orders, 'total' => (int) $r->total,
            'profit' => (int) $r->net - (int) $r->cost,
        ], $rows));
    }
}

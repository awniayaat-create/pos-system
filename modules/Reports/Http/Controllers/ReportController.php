<?php

namespace Modules\Reports\Http\Controllers;

use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Reports\Services\SalesReport;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sales and product reports for a period. Profit and cost only with reports.profit. */
class ReportController extends Controller
{
    public function __construct(private SalesReport $report) {}

    public function sales(Request $request): Response
    {
        $period = $this->period($request);
        $profit = $request->user()->hasPermission('reports.profit');
        $summary = $this->report->summary($period);
        if (! $profit) {
            unset($summary['cost'], $summary['profit'], $summary['margin']);
        }
        $strip = fn (array $rows) => $profit ? $rows : array_map(fn ($r) => array_diff_key($r, ['profit' => 1]), $rows);

        return Inertia::render('Reports::Reports/Sales', [
            'filters' => $this->filters($period),
            'registers' => $this->report->registers(),
            'canProfit' => $profit,
            'summary' => $summary,
            'byDay' => $this->report->byDay($period),
            'byHour' => $this->report->byHour($period),
            'byPayment' => $this->report->byPayment($period),
            'byUser' => $strip($this->report->byUser($period)),
            'byRegister' => $strip($this->report->byRegister($period)),
            'byCategory' => $strip($this->report->byCategory($period)),
        ]);
    }

    public function products(Request $request, ProductCatalog $catalog): Response
    {
        $period = $this->period($request);
        $profit = $request->user()->hasPermission('reports.profit');
        $category = $request->integer('category') ?: null;
        $search = trim((string) $request->query('search', ''));
        $rows = $this->report->products($period, $category, $search, 500);
        if (! $profit) {
            $rows = array_map(fn ($r) => array_diff_key($r, ['cost' => 1, 'profit' => 1, 'margin' => 1]), $rows);
        }

        return Inertia::render('Reports::Reports/Products', [
            'filters' => $this->filters($period) + ['category' => $category, 'search' => $search],
            'registers' => $this->report->registers(),
            'categories' => collect($catalog->categoryNames())->map(fn ($name, $id) => ['value' => $id, 'label' => $name])->values(),
            'canProfit' => $profit,
            'rows' => $rows,
            'totals' => [
                'net' => array_sum(array_column($rows, 'net')),
                'total' => array_sum(array_column($rows, 'total')),
                'profit' => $profit ? array_sum(array_column($rows, 'profit')) : null,
            ],
        ]);
    }

    public function salesCsv(Request $request): StreamedResponse
    {
        $period = $this->period($request);
        $days = $this->report->byDay($period);

        return $this->csv('sales-'.$period['from']->toDateString().'-'.$period['to']->toDateString().'.csv',
            [__('Date'), __('Orders'), __('Sales')],
            array_map(fn ($d) => [$d['date'], $d['orders'], Money::toMajor($d['total'])], $days));
    }

    public function productsCsv(Request $request): StreamedResponse
    {
        $period = $this->period($request);
        $profit = $request->user()->hasPermission('reports.profit');
        $rows = $this->report->products($period, $request->integer('category') ?: null, trim((string) $request->query('search', '')));

        $head = [__('Product'), __('Category'), __('Quantity'), __('Returned'), __('Gross'), __('Discount'), __('Net'), __('Tax'), __('Total')];
        if ($profit) {
            array_push($head, __('Cost'), __('Profit'), __('Margin %'));
        }

        return $this->csv('products-'.$period['from']->toDateString().'-'.$period['to']->toDateString().'.csv', $head,
            array_map(fn ($r) => array_merge(
                [$r['name'], $r['category'], $r['quantity'], $r['returned'], Money::toMajor($r['gross']), Money::toMajor($r['discount']), Money::toMajor($r['net']), Money::toMajor($r['tax']), Money::toMajor($r['total'])],
                $profit ? [Money::toMajor($r['cost']), Money::toMajor($r['profit']), $r['margin']] : [],
            ), $rows));
    }

    private function period(Request $request): array
    {
        return SalesReport::period($request->query('from'), $request->query('to'), $request->query('config'));
    }

    private function filters(array $period): array
    {
        return ['from' => $period['from']->toDateString(), 'to' => $period['to']->toDateString(), 'config' => $period['config']];
    }

    private function csv(string $name, array $head, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads Arabic
            fputcsv($out, $head);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

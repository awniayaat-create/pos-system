<?php

namespace Modules\Reports\Http\Controllers;

use App\Core\Export\Xlsx;
use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Reports\Services\SalesReport;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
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

    /** Tax by rate and by month, for the tax return. */
    public function taxes(Request $request): Response
    {
        $period = $this->period($request);

        return Inertia::render('Reports::Reports/Taxes', [
            'filters' => $this->filters($period),
            'registers' => $this->report->registers(),
            'summary' => $this->report->summary($period),
            'taxes' => $this->report->taxes($period),
            'months' => $this->report->byMonth($period),
        ]);
    }

    /**
     * One Excel workbook for the accountant: summary, months, days, taxes, payments and products
     * (cost and profit only with reports.profit). Amounts in the currency's major units.
     */
    public function accounting(Request $request): BinaryFileResponse
    {
        $period = $this->period($request);
        $profit = $request->user()->hasPermission('reports.profit');
        $m = fn (int $minor) => Money::decimals() === 0 ? $minor : (float) Money::toMajor($minor);
        $s = $this->report->summary($period);
        $currency = config('pos.currency');
        $rtl = (config('pos.locales.'.app()->getLocale().'.dir') ?? 'ltr') === 'rtl';
        $register = $period['config'] ? collect($this->report->registers())->firstWhere('value', $period['config'])['label'] ?? '' : __('All registers');

        $summary = [
            [__('Shop'), config('app.name')],
            [__('From'), $period['from']->toDateString()],
            [__('To'), $period['to']->toDateString()],
            [__('Register'), $register],
            [__('Currency'), $currency],
            [__('Orders'), $s['orders']],
            [__('Refunds'), $s['refunds']],
            [__('Net before tax'), $m($s['net'])],
            [__('Tax'), $m($s['tax'])],
            [__('Discounts'), $m($s['discount'])],
            [__('Refunded'), $m($s['refunded'])],
            [__('Sales'), $m($s['total'])],
        ];
        if ($profit) {
            array_push($summary, [__('Cost of goods'), $m($s['cost'])], [__('Gross profit'), $m($s['profit'])], [__('Margin %'), $s['margin']]);
        }

        $xlsx = (new Xlsx($rtl))
            ->sheet(__('Summary'), [__('Item'), __('Value')], $summary)
            ->sheet(__('By month'), [__('Month'), __('Orders'), __('Net before tax'), __('Discounts'), __('Tax'), __('Refunded'), __('Sales')],
                array_map(fn ($r) => [$r['month'], $r['orders'], $m($r['net']), $m($r['discount']), $m($r['tax']), $m($r['refunded']), $m($r['total'])], $this->report->byMonth($period)))
            ->sheet(__('By day'), [__('Date'), __('Orders'), __('Net before tax'), __('Discounts'), __('Tax'), __('Sales')],
                array_map(fn ($r) => [$r['date'], $r['orders'], $m($r['net']), $m($r['discount']), $m($r['tax']), $m($r['total'])], $this->report->dailyTotals($period)))
            ->sheet(__('Taxes'), [__('Tax'), __('Orders'), __('Taxable sales'), __('Tax collected'), __('Refunded base'), __('Refunded tax'), __('Net tax')],
                array_map(fn ($r) => [$r['name'] ?? __('No tax'), $r['orders'], $m($r['sales_base']), $m($r['sales_tax']), $m($r['refund_base']), $m($r['refund_tax']), $m($r['tax'])], $this->report->taxes($period)))
            ->sheet(__('Payments'), [__('Payment method'), __('Orders'), __('Amount')],
                array_map(fn ($r) => [$r['name'], $r['orders'], $m($r['amount'])], $this->report->byPayment($period)));

        $head = [__('Product'), __('Category'), __('Quantity'), __('Returned'), __('Gross'), __('Discount'), __('Net'), __('Tax'), __('Total')];
        if ($profit) {
            array_push($head, __('Cost'), __('Profit'), __('Margin %'));
        }
        $xlsx->sheet(__('Products'), $head, array_map(fn ($r) => array_merge(
            [$r['name'], $r['category'], (float) $r['quantity'], (float) $r['returned'], $m($r['gross']), $m($r['discount']), $m($r['net']), $m($r['tax']), $m($r['total'])],
            $profit ? [$m($r['cost']), $m($r['profit']), $r['margin']] : [],
        ), $this->report->products($period)));

        return $xlsx->download('accounting-'.$period['from']->toDateString().'-'.$period['to']->toDateString().'.xlsx');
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

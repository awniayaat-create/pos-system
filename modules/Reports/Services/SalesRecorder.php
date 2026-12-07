<?php

namespace Modules\Reports\Services;

use App\Core\Money\Money;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Orders\Data\OrderData;

/** Writes one paid order into the report tables. Safe to call twice for the same order. */
class SalesRecorder
{
    public function __construct(private ProductCatalog $catalog) {}

    public function record(OrderData $order): void
    {
        if (DB::table('report_orders')->where('order_id', $order->id)->exists()) {
            return;
        }

        $local = $order->orderedAt->setTimezone(config('pos.timezone', 'UTC'));
        $date = $local->toDateString();
        $products = $this->catalog->findMany(array_values(array_unique(array_column($order->lines, 'product_id'))));

        $lines = [];
        foreach ($order->lines as $line) {
            $quantity = (string) $line['quantity'];
            $cost = Money::divRound((int) $line['unit_cost'] * Money::fromMajor($quantity, 3), 1000);
            $lines[] = [
                'order_id' => $order->id,
                'line_id' => $line['id'],
                'local_date' => $date,
                'config_id' => $order->configId,
                'user_id' => $order->userId,
                'product_id' => $line['product_id'],
                'product_name' => $line['name'] ?? ($products[$line['product_id']]->name ?? '#'.$line['product_id']),
                'category_id' => $products[$line['product_id']]->categoryId ?? null,
                'quantity' => $quantity,
                'gross' => (int) ($line['gross'] ?? $line['subtotal']),
                'discount' => (int) ($line['discount'] ?? 0),
                'net' => (int) $line['subtotal'],
                'tax' => (int) ($line['tax'] ?? ($line['total'] - $line['subtotal'])),
                'total' => (int) $line['total'],
                'cost' => $cost,
                'is_refund' => $order->isRefund,
            ];
        }

        // Tax by rate; lines without tax count as one "no tax" row so the report adds up to net sales.
        $taxes = [];
        foreach ($order->lines as $line) {
            $rows = $line['taxes'] ?? [];
            if ($rows === []) {
                $rows = [['id' => null, 'name' => '', 'base' => (int) $line['subtotal'], 'amount' => 0]];
            }
            foreach ($rows as $t) {
                $key = $t['id'] ?? 0;
                $taxes[$key] ??= ['order_id' => $order->id, 'local_date' => $date, 'config_id' => $order->configId, 'tax_id' => $t['id'] ?? null,
                    'tax_name' => (string) ($t['name'] ?? ''), 'base' => 0, 'amount' => 0, 'is_refund' => $order->isRefund];
                $taxes[$key]['base'] += (int) ($t['base'] ?? 0);
                $taxes[$key]['amount'] += (int) ($t['amount'] ?? 0);
            }
        }

        DB::transaction(function () use ($order, $local, $date, $lines, $taxes) {
            DB::table('report_orders')->insert([
                'order_id' => $order->id,
                'local_date' => $date,
                'local_hour' => (int) $local->format('G'),
                'weekday' => (int) $local->format('w'),
                'config_id' => $order->configId,
                'session_id' => $order->sessionId,
                'user_id' => $order->userId,
                'customer_id' => $order->customerId,
                'is_refund' => $order->isRefund,
                'net' => array_sum(array_column($lines, 'net')),
                'tax' => array_sum(array_column($lines, 'tax')),
                'discount' => array_sum(array_column($lines, 'discount')),
                'service' => $order->serviceCharge,
                'total' => $order->total,
                'tip' => $order->tip,
                'cost' => array_sum(array_column($lines, 'cost')),
                'ordered_at' => $order->orderedAt->utc(),
            ]);
            foreach (array_chunk($lines, 200) as $chunk) {
                DB::table('report_sales_lines')->insert($chunk);
            }
            $payments = array_map(fn ($p) => [
                'order_id' => $order->id, 'local_date' => $date, 'config_id' => $order->configId,
                'user_id' => $order->userId, 'method_id' => $p['method_id'], 'amount' => (int) $p['amount'],
            ], $order->payments);
            if ($payments) {
                DB::table('report_sales_payments')->insert($payments);
            }
            if ($taxes) {
                DB::table('report_sales_taxes')->insert(array_values($taxes));
            }
        });
    }

    /** Empties the report tables (before a rebuild). */
    public function truncate(): void
    {
        DB::table('report_sales_taxes')->delete();
        DB::table('report_sales_payments')->delete();
        DB::table('report_sales_lines')->delete();
        DB::table('report_orders')->delete();
    }
}

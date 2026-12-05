<?php

namespace Modules\Orders\Services;

use Illuminate\Support\Facades\DB;
use Modules\Orders\Models\Order;
use Modules\Sessions\Contracts\SessionSalesProvider;
use Modules\Sessions\Data\SessionSales;

/** Feeds the Sessions module's X/Z reports with this session's orders. */
class OrderSessionSales implements SessionSalesProvider
{
    public function forSession(int $sessionId): SessionSales
    {
        $sales = Order::where('pos_session_id', $sessionId)->where('is_refund', false);
        $refunds = Order::where('pos_session_id', $sessionId)->where('is_refund', true);

        $taxes = [];
        foreach (DB::table('pos_order_lines')->join('pos_orders', 'pos_orders.id', '=', 'pos_order_lines.pos_order_id')
            ->where('pos_orders.pos_session_id', $sessionId)->pluck('pos_order_lines.taxes') as $json) {
            foreach (json_decode($json ?? '[]', true) ?: [] as $tax) {
                $key = $tax['id'] ?? 0;
                $taxes[$key] ??= ['id' => $tax['id'] ?? null, 'name' => $tax['name'] ?? '', 'base' => 0, 'amount' => 0];
                $taxes[$key]['base'] += $tax['base'];
                $taxes[$key]['amount'] += $tax['amount'];
            }
        }

        return new SessionSales(
            ordersCount: (clone $sales)->count(),
            refundsCount: (clone $refunds)->count(),
            salesTotal: (int) (clone $sales)->sum('total'),
            refundsTotal: (int) (clone $refunds)->sum('total'),
            taxTotal: (int) Order::where('pos_session_id', $sessionId)->sum('tax_total'),
            discountTotal: (int) Order::where('pos_session_id', $sessionId)->sum('discount_total'),
            payments: DB::table('pos_payments')->where('pos_session_id', $sessionId)
                ->groupBy('payment_method_id')->selectRaw('payment_method_id, SUM(amount) as total')
                ->pluck('total', 'payment_method_id')->map(fn ($v) => (int) $v)->all(),
            taxes: array_values($taxes),
            foreign: DB::table('pos_payments')->where('pos_session_id', $sessionId)->whereNotNull('foreign_amount')
                ->groupBy('payment_method_id')->selectRaw('payment_method_id, SUM(foreign_amount) as total')
                ->pluck('total', 'payment_method_id')->map(fn ($v) => (int) $v)->all(),
        );
    }
}

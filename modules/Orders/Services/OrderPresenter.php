<?php

namespace Modules\Orders\Services;

use App\Core\Money\Money;
use Illuminate\Support\Facades\DB;
use Modules\Orders\Models\Order;
use Modules\Orders\Models\OrderLine;
use Modules\Payments\Contracts\PaymentMethods;

/** An order as the cashier screen and the back office read it. */
class OrderPresenter
{
    public function __construct(private PaymentMethods $methods) {}

    public function present(Order $order): array
    {
        $order->loadMissing(['lines', 'payments', 'user:id,name', 'refundedOrder:id,number', 'refunds:id,number,refunded_order_id,total']);
        $methods = $this->methods->all();
        $refunded = DB::table('pos_order_lines')->whereIn('refunded_line_id', $order->lines->pluck('id'))
            ->groupBy('refunded_line_id')->selectRaw('refunded_line_id, SUM(quantity) as qty')->pluck('qty', 'refunded_line_id');

        return [
            'id' => $order->id,
            'client_uuid' => $order->client_uuid,
            'number' => $order->number,
            'session_id' => $order->pos_session_id,
            'config_id' => $order->pos_config_id,
            'cashier' => $order->user?->name,
            'customer_id' => $order->customer_id,
            'is_refund' => $order->is_refund,
            'refund_of' => $order->refundedOrder?->number,
            'refunded_order_id' => $order->refunded_order_id,
            'refunds' => $order->refunds->map(fn ($r) => ['id' => $r->id, 'number' => $r->number, 'total' => $r->total])->all(),
            'subtotal' => $order->subtotal,
            'tax' => $order->tax_total,
            'discount' => $order->discount_total,
            'service' => $order->service_charge,
            'service_percent' => (string) (float) $order->service_percent,
            'order_type' => $order->order_type,
            'pricelist_id' => $order->pricelist_id,
            'tip' => $order->tip,
            'rounding' => $order->rounding,
            'total' => $order->total,
            'paid' => $order->paid_total,
            'change' => $order->change,
            'note' => $order->note,
            'flags' => $order->flags ?? [],
            'ordered_at' => $order->ordered_at->toIso8601String(),
            'lines' => $order->lines->map(fn (OrderLine $l) => [
                'id' => $l->id,
                'product_id' => $l->product_id,
                'name' => $l->name,
                'options' => $l->options ?? [],
                'combo' => $l->combo,
                'serials' => $l->serials ?? [],
                'quantity' => (string) $l->quantity,
                'uom' => $l->uom,
                'unit_price' => $l->unit_price,
                'discount_percent' => (string) (float) $l->discount_percent,
                'discount' => $l->discount,
                'subtotal' => $l->subtotal,
                'tax' => $l->tax,
                'total' => $l->total,
                'taxes' => $l->taxes ?? [],
                'note' => $l->note,
                // What can still be returned from this line.
                'refundable' => $order->is_refund ? '0' : Money::toMajor(
                    Money::fromMajor((string) $l->quantity, 3) - Money::fromMajor(ltrim((string) ($refunded[$l->id] ?? '0'), '-'), 3), 3
                ),
            ])->all(),
            'payments' => $order->payments->map(fn ($p) => [
                'method_id' => $p->payment_method_id,
                'name' => $methods[$p->payment_method_id]?->name ?? '',
                'amount' => $p->amount,
                'tendered' => $p->tendered,
                'currency' => $p->currency,
                'foreign_amount' => $p->foreign_amount !== null ? (int) $p->foreign_amount : null,
            ])->all(),
        ];
    }
}

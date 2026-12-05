<?php

namespace Modules\BranchSync\Listeners;

use Modules\BranchSync\Models\OutboxEntry;
use Modules\BranchSync\Support\HeadOfficeLink;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Orders\Events\OrderPaid;
use Modules\Payments\Contracts\PaymentMethods;

/** A paid order at a branch is written to the outbox right away; branch:sync sends it later. */
class QueueForHeadOffice
{
    public function __construct(private ProductCatalog $catalog, private PaymentMethods $methods) {}

    public function handle(OrderPaid $event): void
    {
        if (! HeadOfficeLink::current()->url) {
            return;
        }
        $order = $event->order;
        $products = $this->catalog->findMany(array_values(array_unique(array_column($order->lines, 'product_id'))));
        $methods = $this->methods->all();

        OutboxEntry::firstOrCreate(['order_id' => $order->id], ['payload' => [
            'key' => (string) $order->id,
            'number' => $order->number,
            'is_refund' => $order->isRefund,
            'total' => $order->total,
            'tax' => array_sum(array_map(fn ($l) => (int) ($l['tax'] ?? ($l['total'] - $l['subtotal'])), $order->lines)),
            'ordered_at' => $order->orderedAt->toIso8601String(),
            'lines' => array_map(fn ($l) => [
                'sku' => $products[$l['product_id']]->sku ?? null,
                'name' => $l['name'] ?? ($products[$l['product_id']]->name ?? '#'.$l['product_id']),
                'quantity' => (string) $l['quantity'],
                'total' => (int) $l['total'],
            ], $order->lines),
            'payments' => array_map(fn ($p) => [
                'name' => $methods[$p['method_id']]->name ?? '#'.$p['method_id'],
                'type' => isset($methods[$p['method_id']]) ? $methods[$p['method_id']]->type->value : null,
                'amount' => (int) $p['amount'],
            ], $order->payments),
        ]]);
    }
}

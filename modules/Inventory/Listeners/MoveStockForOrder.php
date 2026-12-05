<?php

namespace Modules\Inventory\Listeners;

use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Models\StockLocation;
use Modules\Inventory\Models\StockMove;
use Modules\Inventory\Services\StockLedger;
use Modules\Orders\Events\OrderPaid;

/** A sale takes stockable products off the shelf; a refund puts them back. */
class MoveStockForOrder
{
    public function __construct(private StockLedger $ledger, private ProductCatalog $catalog) {}

    public function handle(OrderPaid $event): void
    {
        $order = $event->order;
        if (StockMove::where('reference_type', 'pos_order')->where('reference_id', $order->id)->exists()) {
            return; // already moved
        }

        $shelf = StockLocation::forRegister($order->configId);
        $customers = StockLocation::ofType('customer');
        $products = $this->catalog->findMany(array_column($order->lines, 'product_id'));

        foreach ($order->lines as $line) {
            if (! ($products[$line['product_id']] ?? null)?->tracksStock()) {
                continue;
            }
            $qty = ltrim($line['quantity'], '-');
            $refund = str_starts_with($line['quantity'], '-');
            $this->ledger->move($line['product_id'], $refund ? $customers : $shelf, $refund ? $shelf : $customers, $qty, [
                'type' => 'pos_order', 'id' => $order->id, 'reference' => $order->number,
                'unit_cost' => $line['unit_cost'], 'user_id' => $order->userId, 'done_at' => $order->orderedAt,
            ]);
        }
    }
}

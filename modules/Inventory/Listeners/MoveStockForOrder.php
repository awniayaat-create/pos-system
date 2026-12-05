<?php

namespace Modules\Inventory\Listeners;

use App\Core\Money\Money;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Contracts\StockComponents;
use Modules\Inventory\Models\StockLocation;
use Modules\Inventory\Models\StockMove;
use Modules\Inventory\Services\StockLedger;
use Modules\Orders\Events\OrderPaid;

/** A sale takes stockable products off the shelf; a refund puts them back. */
class MoveStockForOrder
{
    public function __construct(private StockLedger $ledger, private ProductCatalog $catalog, private StockComponents $components) {}

    public function handle(OrderPaid $event): void
    {
        $order = $event->order;
        if (StockMove::where('reference_type', 'pos_order')->where('reference_id', $order->id)->exists()) {
            return; // already moved
        }

        $shelf = StockLocation::forRegister($order->configId);
        $customers = StockLocation::ofType('customer');
        // A dish with a recipe takes its ingredients instead of itself.
        $moves = [];
        foreach ($order->lines as $line) {
            $qtyMilli = Money::fromMajor(ltrim($line['quantity'], '-'), 3);
            $refund = str_starts_with($line['quantity'], '-');
            $parts = $this->components->componentsFor($line['product_id']);
            if ($parts === null) {
                $moves[] = [$line['product_id'], $qtyMilli, $refund, $line['unit_cost']];

                continue;
            }
            foreach ($parts as $part) {
                $moves[] = [$part['product_id'], Money::divRound($qtyMilli * Money::fromMajor($part['quantity'], 4), 10000), $refund, null];
            }
        }
        $products = $this->catalog->findMany(array_column($moves, 0));

        foreach ($moves as [$productId, $milli, $refund, $unitCost]) {
            $product = $products[$productId] ?? null;
            if (! $product?->tracksStock() || $milli <= 0) {
                continue;
            }
            $this->ledger->move($productId, $refund ? $customers : $shelf, $refund ? $shelf : $customers, Money::toMajor($milli, 3), [
                'type' => 'pos_order', 'id' => $order->id, 'reference' => $order->number,
                'unit_cost' => $unitCost ?? $product->cost, 'user_id' => $order->userId, 'done_at' => $order->orderedAt,
            ]);
        }
    }
}

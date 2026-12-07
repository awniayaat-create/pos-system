<?php

namespace Modules\Inventory\Services;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Actions\SavePicking;
use Modules\Inventory\Actions\ValidatePicking;
use Modules\Inventory\Contracts\StockOperations;
use Modules\Inventory\Events\StockCostsChanged;
use Modules\Inventory\Models\Picking;
use Modules\Inventory\Models\StockLocation;
use Modules\Inventory\Models\Supplier;

class LedgerStockOperations implements StockOperations
{
    public function __construct(private StockLedger $ledger, private ProductCatalog $catalog, private AverageCost $avco) {}

    public function shelves(): array
    {
        return StockLocation::internal()->with('warehouse')->orderBy('id')->get()
            ->map(fn (StockLocation $l) => ['id' => $l->id, 'name' => trim(($l->warehouse?->name ? $l->warehouse->name.' / ' : '').$l->name)])->all();
    }

    public function produce(int $productId, string $quantity, array $components, ?int $shelfId, array $reference): array
    {
        $shelf = $this->shelf($shelfId);
        $production = StockLocation::ofType('production');
        $qtyMilli = Money::fromMajor($quantity, 3);
        abort_if($qtyMilli <= 0, 422, __('Make at least some.'));

        return DB::transaction(function () use ($productId, $quantity, $components, $shelf, $production, $qtyMilli, $reference) {
            $products = $this->catalog->findMany([$productId, ...array_column($components, 'product_id')]);
            $total = 0;
            foreach ($components as $c) {
                $cost = $products[$c['product_id']]?->cost ?? 0;
                $total += Money::divRound(Money::fromMajor($c['quantity'], 3) * $cost, 1000);
                if ($products[$c['product_id']]?->tracksStock()) {
                    $this->ledger->move($c['product_id'], $shelf, $production, $c['quantity'], ['unit_cost' => $cost, 'reason' => 'production'] + $reference);
                }
            }
            $unit = Money::divRound($total * 1000, $qtyMilli);
            $product = $products[$productId];
            if ($product->tracksStock()) {
                $newCost = $this->avco->blend($productId, $product->cost, $qtyMilli, $unit);
                $this->ledger->move($productId, $production, $shelf, $quantity, ['unit_cost' => $unit, 'reason' => 'production'] + $reference);
                $this->catalog->setCost($productId, $newCost);
                StockCostsChanged::dispatch([$productId]);
            }

            return ['cost' => $total, 'unit_cost' => $unit];
        });
    }

    public function scrap(int $productId, string $quantity, ?int $shelfId, string $reason, array $reference = []): int
    {
        $product = $this->catalog->find($productId) ?? abort(404);
        $move = $this->ledger->move($productId, $this->shelf($shelfId), StockLocation::ofType('scrap'), $quantity, ['unit_cost' => $product->cost, 'reason' => mb_substr($reason, 0, 190)] + $reference);
        Audit::log('stock.scrapped', $move, ['product' => $product->name, 'quantity' => $quantity, 'reason' => $reason]);

        return Money::divRound(Money::fromMajor($quantity, 3) * $product->cost, 1000);
    }

    public function suppliers(): array
    {
        return Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name', 'phone'])
            ->map(fn (Supplier $s) => ['id' => $s->id, 'name' => $s->name, 'phone' => $s->phone])->all();
    }

    public function reorderNeeds(): array
    {
        $needs = [];
        foreach (app(LowStock::class)->forLocation() as $row) {
            $id = $row['product_id'];
            $needs[$id] ??= ['product_id' => $id, 'on_hand' => 0, 'to_order' => 0];
            $needs[$id]['on_hand'] += Money::fromMajor($row['on_hand'], 3);
            $needs[$id]['to_order'] += Money::fromMajor($row['to_order'], 3);
        }

        return array_values(array_map(fn ($n) => ['product_id' => $n['product_id'], 'on_hand' => Money::toMajor($n['on_hand'], 3), 'to_order' => Money::toMajor($n['to_order'], 3)],
            array_filter($needs, fn ($n) => $n['to_order'] > 0)));
    }

    public function receive(array $lines, ?int $shelfId, ?int $supplierId, string $reference, int $userId): string
    {
        $user = User::findOrFail($userId);

        return DB::transaction(function () use ($lines, $shelfId, $supplierId, $reference, $user) {
            $picking = app(SavePicking::class)(null, [
                'type' => Picking::RECEIPT, 'supplier_id' => $supplierId, 'to_location_id' => $this->shelf($shelfId)->id,
                'reference' => mb_substr($reference, 0, 64), 'lines' => $lines,
            ], $user);

            return app(ValidatePicking::class)($picking, $user)->number;
        });
    }

    private function shelf(?int $id): StockLocation
    {
        return ($id ? StockLocation::internal()->find($id) : null) ?? StockLocation::main();
    }

    public function deliver(array $lines, ?int $shelfId, array $reference, int $userId): int
    {
        return DB::transaction(function () use ($lines, $shelfId, $reference, $userId) {
            $shelf = $this->shelf($shelfId);
            $customers = StockLocation::ofType('customer');
            $products = $this->catalog->findMany(array_map(fn ($l) => (int) $l['product_id'], $lines));
            $cost = 0;
            foreach ($lines as $line) {
                $product = $products[(int) $line['product_id']] ?? null;
                $milli = Money::fromMajor((string) $line['quantity'], 3);
                if (! $product?->tracksStock() || $milli === 0) {
                    continue;
                }
                $back = $milli < 0;
                $this->ledger->move($product->id, $back ? $customers : $shelf, $back ? $shelf : $customers, Money::toMajor(abs($milli), 3),
                    ['unit_cost' => $product->cost, 'user_id' => $userId] + $reference);
                $cost += Money::divRound($milli * $product->cost, 1000);
            }

            return $cost;
        });
    }
}

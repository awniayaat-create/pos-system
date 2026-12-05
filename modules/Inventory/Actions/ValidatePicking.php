<?php

namespace Modules\Inventory\Actions;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Events\StockCostsChanged;
use Modules\Inventory\Models\Picking;
use Modules\Inventory\Services\AverageCost;
use Modules\Inventory\Services\StockLedger;

/**
 * Moves the goods of a receipt or transfer. A receipt also updates each
 * product's average cost. Done documents are never edited again.
 */
class ValidatePicking
{
    public function __construct(private StockLedger $ledger, private ProductCatalog $catalog, private AverageCost $avco) {}

    public function __invoke(Picking $picking, User $user): Picking
    {
        return DB::transaction(function () use ($picking, $user) {
            $picking = Picking::whereKey($picking->id)->lockForUpdate()->with(['lines', 'from', 'to'])->firstOrFail();
            if (! $picking->isDraft()) {
                throw ValidationException::withMessages(['state' => __('This document is already done.')]);
            }
            if ($picking->lines->isEmpty()) {
                throw ValidationException::withMessages(['lines' => __('Add at least one product.')]);
            }

            $products = $this->catalog->findMany($picking->lines->pluck('product_id')->all());
            $costChanged = [];
            foreach ($picking->lines as $line) {
                $product = $products[$line->product_id] ?? null;
                if (! $product?->tracksStock()) {
                    throw ValidationException::withMessages(['lines' => __(':name does not keep stock.', ['name' => $product?->name ?? '#'.$line->product_id])]);
                }
                $qty = (string) $line->quantity;
                $unitCost = $product->cost;

                if ($picking->type === Picking::RECEIPT) {
                    $unitCost = $line->unit_cost;
                    $newCost = $this->avco->blend($product->id, $product->cost, Money::fromMajor($qty, 3), $line->unit_cost);
                    if ($newCost !== $product->cost) {
                        $this->catalog->setCost($product->id, $newCost);
                        $costChanged[] = $product->id;
                    }
                }

                $this->ledger->move($product->id, $picking->from, $picking->to, $qty, [
                    'type' => $picking->type, 'id' => $picking->id, 'reference' => $picking->number,
                    'unit_cost' => $unitCost, 'user_id' => $user->id,
                    'lot' => $picking->type === Picking::RECEIPT ? ['code' => $line->lot_code, 'expires_on' => $line->expires_on ? substr((string) $line->expires_on, 0, 10) : null] : null,
                ]);
            }

            $picking->update(['state' => 'done', 'validated_by' => $user->id, 'done_at' => now()]);
            Audit::log("stock.{$picking->type}_validated", $picking, ['lines' => $picking->lines->count()], $user->id);
            if ($costChanged) {
                StockCostsChanged::dispatch($costChanged); // dishes made of these follow
            }

            return $picking;
        });
    }
}

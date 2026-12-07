<?php

namespace Modules\Combos\Actions;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use Illuminate\Support\Facades\DB;
use Modules\Combos\Models\ComboGroup;

/** Replaces a combo product's groups and items (an empty list removes the combo). */
class SaveCombo
{
    /**
     * @param  list<array{name: string, items: list<array{product_id: int, extra_price?: mixed}>}>  $groups
     * @param  array<int, mixed>  $known  products that exist, keyed by id
     */
    public function __invoke(int $productId, array $groups, array $known = []): void
    {
        DB::transaction(function () use ($productId, $groups, $known) {
            ComboGroup::where('product_id', $productId)->get()->each->delete();
            foreach (array_values($groups) as $g => $group) {
                $row = ComboGroup::create(['product_id' => $productId, 'name' => $group['name'], 'sort' => $g]);
                foreach (array_values($group['items']) as $i => $item) {
                    if (! isset($known[(int) $item['product_id']])) {
                        continue;
                    }
                    $row->items()->create(['product_id' => (int) $item['product_id'], 'extra_price' => Money::fromMajor((string) ($item['extra_price'] ?? '0')), 'sort' => $i]);
                }
            }
            Audit::log($groups ? 'combo.saved' : 'combo.deleted', null, ['product_id' => $productId, 'groups' => $groups]);
        });
    }
}

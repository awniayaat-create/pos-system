<?php

namespace Modules\Inventory\Services;

use App\Core\Money\Money;
use Illuminate\Support\Facades\DB;

/** Products at or below their reorder level. */
class LowStock
{
    /** @return list<array{product_id: int, location_id: int, on_hand: string, min: string, max: ?string, to_order: string}> */
    public function forLocation(?int $locationId = null): array
    {
        $rows = DB::table('stock_reorder_rules as r')
            ->leftJoin('stock_quants as q', fn ($j) => $j->on('q.product_id', '=', 'r.product_id')->on('q.location_id', '=', 'r.location_id'))
            ->when($locationId, fn ($q) => $q->where('r.location_id', $locationId))
            ->select('r.product_id', 'r.location_id', 'r.min_quantity', 'r.max_quantity', DB::raw('COALESCE(q.quantity, 0) as on_hand'))
            ->get();

        $low = [];
        foreach ($rows as $row) {
            $onHand = Money::fromMajor((string) $row->on_hand, 3);
            $min = Money::fromMajor((string) $row->min_quantity, 3);
            if ($onHand > $min) {
                continue;
            }
            $target = $row->max_quantity !== null ? Money::fromMajor((string) $row->max_quantity, 3) : $min;
            $low[] = [
                'product_id' => (int) $row->product_id,
                'location_id' => (int) $row->location_id,
                'on_hand' => Money::toMajor($onHand, 3),
                'min' => Money::toMajor($min, 3),
                'max' => $row->max_quantity !== null ? (string) $row->max_quantity : null,
                'to_order' => Money::toMajor(max(0, $target - $onHand), 3),
            ];
        }

        return $low;
    }
}

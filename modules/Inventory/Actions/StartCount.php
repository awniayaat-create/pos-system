<?php

namespace Modules\Inventory\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Models\StockCount;
use Modules\Inventory\Models\StockLocation;
use Modules\Inventory\Models\StockQuant;

/**
 * Starts counting a location: every stockable product (or the ones given)
 * gets a line with the quantity the system expects right now.
 */
class StartCount
{
    public function __construct(private ProductCatalog $catalog) {}

    /** @param  list<int>|null  $productIds */
    public function __invoke(StockLocation $location, User $user, ?array $productIds = null, ?string $note = null): StockCount
    {
        return DB::transaction(function () use ($location, $user, $productIds, $note) {
            $count = StockCount::create([
                'number' => sprintf('C/%05d', StockCount::lockForUpdate()->count() + 1),
                'location_id' => $location->id,
                'user_id' => $user->id,
                'note' => $note,
            ]);

            $onHand = StockQuant::where('location_id', $location->id)->pluck('quantity', 'product_id');
            $ids = $productIds ?? array_map(fn ($p) => $p['id'], array_filter($this->catalog->posCatalog()['products'], fn ($p) => $p['type'] === 'stockable'));
            $ids = array_unique([...$ids, ...($productIds === null ? $onHand->keys()->all() : [])]);
            foreach ($ids as $id) {
                $count->lines()->create(['product_id' => $id, 'expected' => (string) ($onHand[$id] ?? '0')]);
            }

            return $count;
        });
    }
}

<?php

namespace Modules\Market\Actions;

use App\Core\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Market\Models\Store;
use Modules\Market\Services\SellerMenu;

/** The store shows to customers, once it has something to sell. */
class OpenStore
{
    public function __construct(private SellerMenu $menu) {}

    public function __invoke(Store $store): void
    {
        DB::transaction(function () use ($store) {
            if ($this->menu->live($store) === []) {
                throw ValidationException::withMessages(['store' => __('Approve some of its items first: customers would find it empty.')]);
            }
            if ($store->lat === null) {
                throw ValidationException::withMessages(['store' => __('Its place on the map is missing: the delivery fee depends on it.')]);
            }
            $store->update(['is_active' => true, 'open_requested_at' => null]);
            Audit::log('market_store.opened', $store, ['name' => $store->name]);
        });
    }
}

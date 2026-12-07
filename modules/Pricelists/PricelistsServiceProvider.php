<?php

namespace Modules\Pricelists;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\DB;
use Modules\Orders\Contracts\OrderPricing;
use Modules\Pricelists\Models\OrderType;
use Modules\Pricelists\Models\Pricelist;
use Modules\Pricelists\Services\EloquentOrderPricing;

class PricelistsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Pricelists';
    }

    public function register(): void
    {
        $this->app->singleton(OrderPricing::class, EloquentOrderPricing::class);
    }

    protected function bootModule(): void
    {
        // The cashier screen prices with the lists itself, also offline.
        $this->app->make(Hooks::class)->add('pos.bootstrap', function (array $props) {
            $lists = Pricelist::with('items')->where('is_active', true)->orderBy('name')->get();
            $props['pricing'] = [
                'pricelists' => $lists->map->toEngine()->values()->all(),
                'default_pricelist_id' => $lists->firstWhere('is_default', true)?->id,
                'order_types' => OrderType::where('is_active', true)->orderBy('sort')->orderBy('id')->get()->map->toPos()->all(),
                'customer_pricelists' => (object) DB::table('pricelist_customer')->whereIn('pricelist_id', $lists->pluck('id'))->pluck('pricelist_id', 'customer_id')->all(),
            ];

            return $props;
        });
    }
}

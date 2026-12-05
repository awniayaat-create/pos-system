<?php

namespace Modules\Promotions;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use Modules\Orders\Contracts\PromotionPolicy;
use Modules\Promotions\Models\Promotion;
use Modules\Promotions\Services\EloquentPromotionPolicy;

class PromotionsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Promotions';
    }

    public function register(): void
    {
        $this->app->singleton(PromotionPolicy::class, EloquentPromotionPolicy::class);
    }

    protected function bootModule(): void
    {
        // The cashier screen gets the running promotions and applies them itself (also offline).
        $this->app->make(Hooks::class)->add('pos.bootstrap', function (array $props) {
            $props['promotions'] = Promotion::where('is_active', true)
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', now()->subDay()->toDateString()))
                ->orderBy('id')->get()->map->toEngine()->all();

            return $props;
        });
    }
}

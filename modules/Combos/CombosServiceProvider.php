<?php

namespace Modules\Combos;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use Modules\Combos\Models\ComboGroup;
use Modules\Combos\Services\EloquentComboMenus;
use Modules\Orders\Contracts\ComboMenus;

class CombosServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Combos';
    }

    public function register(): void
    {
        $this->app->singleton(ComboMenus::class, EloquentComboMenus::class);
    }

    protected function bootModule(): void
    {
        // The cashier screen asks for the picks itself, also offline.
        $this->app->make(Hooks::class)->add('pos.bootstrap', function (array $props) {
            $props['combos'] = (object) ComboGroup::with('items')->orderBy('sort')->orderBy('id')->get()
                ->groupBy('product_id')->map(fn ($groups) => $groups->map->toPos()->values()->all())->all();

            return $props;
        });
    }
}

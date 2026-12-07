<?php

namespace Modules\StoreMap;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use Modules\StoreMap\Models\Area;

class StoreMapServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'StoreMap';
    }

    protected function bootModule(): void
    {
        $hooks = $this->app->make(Hooks::class);

        // "Where is it?" on the cashier screen, once the shop has drawn its map.
        $hooks->add('pos.bootstrap', function (array $props, $user = null) {
            if ($user?->hasPermission('storemap.view') && Area::exists()) {
                $props['storemap'] = ['data' => route('storemap.data'), 'find' => route('storemap.find'), 'page' => route('storemap.show')];
            }

            return $props;
        });

        // The warehouse app opens the map to show where a product goes.
        $hooks->add('stock_app.modes', fn (array $modes, $user) => $user?->hasPermission('storemap.view')
            ? [...$modes, ['key' => 'storemap', 'link' => route('storemap.show'), 'label' => __('Store map'), 'icon' => 'box', 'product_param' => 'product', 'product_label' => __('Show on the shelves')]]
            : $modes, priority: 200);
    }
}

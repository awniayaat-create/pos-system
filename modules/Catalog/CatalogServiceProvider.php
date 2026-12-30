<?php

namespace Modules\Catalog;

use App\Core\Modules\ModuleServiceProvider;
use App\Core\Settings\SettingsRegistry;
use Modules\Catalog\Contracts\CatalogExchange;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Catalog\Contracts\ProductEditor;
use Modules\Catalog\Services\EloquentProductCatalog;
use Modules\Catalog\Services\EloquentProductEditor;
use Modules\Catalog\Services\SnapshotCatalogExchange;

class CatalogServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Catalog';
    }

    public function register(): void
    {
        $this->app->singleton(ProductCatalog::class, EloquentProductCatalog::class);
        $this->app->singleton(ProductEditor::class, EloquentProductEditor::class);
        $this->app->singleton(CatalogExchange::class, SnapshotCatalogExchange::class);
    }

    protected function bootModule(): void
    {
        $settings = $this->app->make(SettingsRegistry::class);
        $settings->register('catalog.scale_prefixes', 'Barcodes', 'text', '20,21,22,23,24,25,26,27,28,29', 'Scale barcode prefixes');
        $settings->register('catalog.scale_mode', 'Barcodes', 'select', 'weight', 'Scale barcodes carry', ['weight' => 'Weight (grams)', 'price' => 'Price']);
    }
}

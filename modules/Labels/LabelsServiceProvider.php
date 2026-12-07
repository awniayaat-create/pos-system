<?php

namespace Modules\Labels;

use App\Core\Modules\ModuleServiceProvider;
use App\Core\Settings\SettingsRegistry;

class LabelsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Labels';
    }

    protected function bootModule(): void
    {
        $this->app->make(SettingsRegistry::class)->register('labels.barcode_prefix', 'Barcodes', 'text', '299', 'Prefix of barcodes made for products without one');
    }
}

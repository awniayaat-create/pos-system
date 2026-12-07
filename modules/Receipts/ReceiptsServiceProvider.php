<?php

namespace Modules\Receipts;

use App\Core\Modules\ModuleServiceProvider;
use App\Core\Settings\SettingsRegistry;

/**
 * Receipts are rendered on the cashier screen (resources/js/Receipt.vue) from
 * a plain receipt object, then printed through the browser or, when it is
 * installed, the local hardware bridge. Other modules add lines to a receipt
 * through the 'receipt.blocks' hook on the JS side.
 */
class ReceiptsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Receipts';
    }

    protected function bootModule(): void
    {
        $settings = $this->app->make(SettingsRegistry::class);
        $settings->register('receipts.width', 'Receipt', 'select', '80', 'Paper width', ['58' => '58 mm', '80' => '80 mm']);
        $settings->register('receipts.show_taxes', 'Receipt', 'boolean', true, 'Show the tax breakdown');
        $settings->register('receipts.show_qr', 'Receipt', 'boolean', true, 'Print a QR code with the order number');
        $settings->register('receipts.zatca_qr', 'Receipt', 'boolean', false, 'Print the Saudi tax invoice QR code (ZATCA) instead');
        $settings->register('receipts.auto_print', 'Receipt', 'boolean', true, 'Print automatically after payment');
        $settings->register('hardware.bridge_url', 'Hardware', 'text', config('pos.bridge_url'), 'Address of the hardware bridge on the cashier computer');
        $settings->register('hardware.bridge_token', 'Hardware', 'text', '', 'Hardware bridge token (optional)');
    }
}

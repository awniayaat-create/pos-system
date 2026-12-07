<?php

namespace Modules\Orders\Services;

use App\Core\Hooks\Hooks;
use App\Models\Setting;
use App\Models\User;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Payments\Contracts\PaymentMethods;
use Modules\Sessions\Contracts\PosSessions;

/**
 * Everything a cashier screen needs to sell without the server: the
 * register, its open session, the catalog, payment methods and settings.
 * The web screen gets it as page props, apps from the API.
 */
class PosBootstrap
{
    public function __construct(private PosSessions $sessions, private ProductCatalog $catalog, private PaymentMethods $methods, private Hooks $hooks) {}

    /** @return array<string, mixed>|null null when the register does not exist or is switched off */
    public function forRegister(int $configId, User $user): ?array
    {
        $register = collect($this->sessions->registers())->first(fn ($r) => $r['config']->id === $configId);
        if (! $register) {
            return null;
        }
        $config = $register['config'];
        $allowed = $config->paymentMethodIds;

        $props = [
            'config' => $config->toArray(),
            'session' => $register['open_session']?->toArray(),
            'catalog' => $this->catalog->posCatalog(),
            'paymentMethods' => array_values(array_map(fn ($m) => $m->toArray(), array_filter($this->methods->active(), fn ($m) => ! $allowed || in_array($m->id, $allowed, true)))),
            'settings' => $this->settings(),
            'cashier' => $user->only(['id', 'name', 'role']),
            'served_at' => now()->getTimestampMs(),
            'promotions' => [],
        ];

        // Modules add what their part of the screen needs (promotions, loyalty, tables…).
        return $this->hooks->filter('pos.bootstrap', $props, $user);
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        return [
            'max_discount_percent' => (float) Setting::get('pricing.max_discount_percent', 20),
            'tips' => (bool) Setting::get('orders.tips', true),
            'cash_rounding' => (int) Setting::get('pricing.cash_rounding', 0),
            'rounding_mode' => (string) Setting::get('pricing.rounding_mode', 'nearest'),
            'denominations' => array_values(array_filter(array_map('intval', explode(',', (string) Setting::get('sessions.denominations', ''))))),
            'receipt' => [
                'width' => (string) Setting::get('receipts.width', '80'),
                'show_taxes' => (bool) Setting::get('receipts.show_taxes', true),
                'show_qr' => (bool) Setting::get('receipts.show_qr', true),
                'zatca_qr' => (bool) Setting::get('receipts.zatca_qr', false),
                'auto_print' => (bool) Setting::get('receipts.auto_print', true),
            ],
            'company' => [
                'name' => Setting::get('company.name'),
                'phone' => Setting::get('company.phone'),
                'address' => Setting::get('company.address'),
                'tax_id' => Setting::get('company.tax_id'),
            ],
            'bridge_url' => (string) Setting::get('hardware.bridge_url', config('pos.bridge_url')),
            'bridge_token' => (string) Setting::get('hardware.bridge_token', ''),
            'heartbeat_seconds' => 60,
            'catalog_refresh_seconds' => (int) config('pos.sync.changes_poll_seconds', 60),
            'sync_batch' => (int) config('pos.sync.batch_size', 50),
            'timezone' => (string) config('pos.timezone'),
        ];
    }
}

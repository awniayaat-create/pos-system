<?php

namespace Modules\Orders\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Payments\Contracts\PaymentMethods;
use Modules\Sessions\Contracts\PosSessions;

/** The cashier screen. */
class PosController extends Controller
{
    /** Pick a register (straight in when there is only one). */
    public function index(PosSessions $sessions): Response|RedirectResponse
    {
        $registers = $sessions->registers();
        if (count($registers) === 1) {
            return redirect()->route('pos.screen', $registers[0]['config']->id);
        }

        return Inertia::render('Orders::Pos/Registers', [
            'configs' => array_map(fn ($r) => [
                'id' => $r['config']->id, 'name' => $r['config']->name, 'code' => $r['config']->code,
                'open_session' => $r['open_session'] ? ['name' => $r['open_session']->name(), 'opened_by' => $r['opened_by']] : null,
            ], $registers),
        ]);
    }

    public function screen(Request $request, int $posConfig, PosSessions $sessions, ProductCatalog $catalog, PaymentMethods $methods): Response
    {
        $register = collect($sessions->registers())->first(fn ($r) => $r['config']->id === $posConfig);
        abort_unless($register, 404);
        $config = $register['config'];
        $allowed = $config->paymentMethodIds;

        return Inertia::render('Orders::Pos/Screen', [
            'config' => $config->toArray(),
            'session' => $register['open_session']?->toArray(),
            'catalog' => $catalog->posCatalog(),
            'paymentMethods' => array_values(array_map(fn ($m) => $m->toArray(), array_filter($methods->active(), fn ($m) => ! $allowed || in_array($m->id, $allowed, true)))),
            'settings' => [
                'max_discount_percent' => (float) Setting::get('pricing.max_discount_percent', 20),
                'cash_rounding' => (int) Setting::get('pricing.cash_rounding', 0),
                'denominations' => array_values(array_filter(array_map('intval', explode(',', (string) Setting::get('sessions.denominations', ''))))),
                'receipt' => [
                    'width' => (string) Setting::get('receipts.width', '80'),
                    'show_taxes' => (bool) Setting::get('receipts.show_taxes', true),
                    'show_qr' => (bool) Setting::get('receipts.show_qr', true),
                    'auto_print' => (bool) Setting::get('receipts.auto_print', true),
                ],
                'company' => [
                    'name' => Setting::get('company.name'),
                    'phone' => Setting::get('company.phone'),
                    'address' => Setting::get('company.address'),
                    'tax_id' => Setting::get('company.tax_id'),
                ],
            ],
            'cashier' => $request->user()->only(['id', 'name', 'role']),
        ]);
    }
}

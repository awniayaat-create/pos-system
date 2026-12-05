<?php

namespace Modules\Inventory\Http\Controllers;

use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Contracts\StockOperations;
use Modules\Inventory\Models\StockLot;

/** Lots that have expired or will soon, and throwing them away. */
class ExpiryController extends Controller
{
    public function index(Request $request, ProductCatalog $catalog): Response
    {
        $days = max(1, $request->integer('days') ?: (int) Setting::get('inventory.expiry_days', 30));
        $today = now(config('pos.timezone'))->toDateString();
        $lots = StockLot::with('location:id,name')->where('quantity', '>', 0)->whereNotNull('expires_on')
            ->where('expires_on', '<=', now(config('pos.timezone'))->addDays($days)->toDateString())
            ->orderBy('expires_on')->limit(500)->get();
        $products = $catalog->findMany($lots->pluck('product_id')->unique()->all());

        return Inertia::render('Inventory::Expiry', [
            'days' => $days,
            'lots' => $lots->map(fn (StockLot $l) => [
                'id' => $l->id, 'product' => $products[$l->product_id]?->name ?? '#'.$l->product_id, 'uom' => $products[$l->product_id]?->uom ?? 'unit',
                'code' => $l->code, 'location' => $l->location?->name, 'quantity' => (string) (float) $l->quantity,
                'value' => Money::divRound(Money::fromMajor((string) $l->quantity, 3) * ($products[$l->product_id]?->cost ?? 0), 1000),
                'expires_on' => $l->expires_on->toDateString(), 'expired' => $l->expires_on->toDateString() < $today,
                'days_left' => (int) now(config('pos.timezone'))->startOfDay()->diffInDays($l->expires_on, false),
            ]),
        ]);
    }

    public function scrap(Request $request, StockLot $lot, StockOperations $stock): RedirectResponse
    {
        abort_if((float) $lot->quantity <= 0, 422);
        $stock->scrap($lot->product_id, (string) $lot->quantity, $lot->location_id, __('Expired').($lot->code ? ' · '.$lot->code : ''), ['user_id' => $request->user()->id]);

        return back()->with('success', __('Written off.'));
    }
}

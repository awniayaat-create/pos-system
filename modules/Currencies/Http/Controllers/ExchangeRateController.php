<?php

namespace Modules\Currencies\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Catalog\Data\ProductData;
use Modules\Currencies\Services\ExchangeRates;

/** The day's dollar rate, its history, and the products priced in dollars. */
class ExchangeRateController extends Controller
{
    public function index(Request $request, ExchangeRates $rates, ProductCatalog $catalog): Response
    {
        $currency = $request->query('currency', array_key_first(config('pos.foreign_currencies')));
        abort_unless(isset(config('pos.foreign_currencies')[$currency]), 404);
        $prices = DB::table('foreign_prices')->where('currency', $currency)->orderBy('product_id')->get();
        $products = $catalog->findMany($prices->pluck('product_id')->all());

        return Inertia::render('Currencies::ExchangeRate', [
            'currency' => $currency,
            'currencies' => array_keys(config('pos.foreign_currencies')),
            'spec' => config('pos.foreign_currencies.'.$currency),
            'rate' => $rates->rate($currency),
            'history' => DB::table('exchange_rates')->leftJoin('users', 'users.id', '=', 'exchange_rates.user_id')
                ->where('currency', $currency)->orderByDesc('exchange_rates.id')->limit(20)
                ->get(['exchange_rates.rate', 'exchange_rates.note', 'exchange_rates.created_at', 'users.name as user'])
                ->map(fn ($r) => ['rate' => (float) $r->rate, 'note' => $r->note, 'user' => $r->user, 'at' => $r->created_at ? Carbon::parse($r->created_at)->toIso8601String() : null]),
            'prices' => $prices->filter(fn ($p) => isset($products[$p->product_id]))->map(fn ($p) => [
                'product_id' => $p->product_id, 'name' => $products[$p->product_id]->name, 'sku' => $products[$p->product_id]->sku,
                'amount' => (int) $p->amount, 'price' => $products[$p->product_id]->price,
            ])->values(),
            'roundStep' => (int) Setting::get('currencies.round_to', 250),
            'canManage' => $request->user()->hasPermission('currencies.manage'),
        ]);
    }

    public function store(Request $request, ExchangeRates $rates): RedirectResponse
    {
        $data = $request->validate([
            'currency' => ['required', Rule::in(array_keys(config('pos.foreign_currencies')))],
            'rate' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $changed = $rates->set($data['currency'], (string) $data['rate'], $request->user()->id, $data['note'] ?? null);

        return back()->with('success', __('New rate saved. :n prices changed.', ['n' => $changed]));
    }

    public function products(Request $request, ProductCatalog $catalog): JsonResponse
    {
        return response()->json($catalog->paginate($request->query('q'), perPage: 10)->getCollection()
            ->map(fn (ProductData $p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'price' => $p->price])->values());
    }

    public function price(Request $request, ExchangeRates $rates, ProductCatalog $catalog): RedirectResponse
    {
        $data = $request->validate([
            'currency' => ['required', Rule::in(array_keys(config('pos.foreign_currencies')))],
            'product_id' => ['required', 'integer'],
            'amount' => ['nullable', 'integer', 'min:1'], // empty: back to a local price
        ]);
        abort_unless($catalog->find($data['product_id']), 404);
        if (empty($data['amount'])) {
            DB::table('foreign_prices')->where('product_id', $data['product_id'])->delete();
        } else {
            DB::table('foreign_prices')->updateOrInsert(['product_id' => $data['product_id']],
                ['currency' => $data['currency'], 'amount' => $data['amount'], 'updated_at' => now(), 'created_at' => now()]);
            if (($local = $rates->localPrice($data['amount'], $data['currency'])) !== null) {
                $catalog->setPrice($data['product_id'], $local, 'priced in '.$data['currency']);
            }
        }
        Audit::log('currency.product_price', null, $data);

        return back()->with('success', __('Saved.'));
    }
}

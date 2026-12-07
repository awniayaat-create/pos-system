<?php

namespace Modules\Pricelists\Http\Controllers;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Pricelists\Actions\SavePricelist;
use Modules\Pricelists\Models\OrderType;
use Modules\Pricelists\Models\Pricelist;

class PricelistController extends Controller
{
    public function index(ProductCatalog $catalog, CustomerDirectory $customers): Response
    {
        $pos = $catalog->posCatalog();
        $assigned = DB::table('pricelist_customer')->get();
        $names = $customers->findMany($assigned->pluck('customer_id')->all());

        return Inertia::render('Pricelists::Index', [
            'pricelists' => Pricelist::with('items')->orderByDesc('is_default')->orderBy('name')->get()->map(fn (Pricelist $p) => [
                'id' => $p->id, 'name' => $p->name, 'is_default' => $p->is_default, 'is_active' => $p->is_active,
                'items' => $p->items->map->toEngine()->all(),
                'customers' => $assigned->where('pricelist_id', $p->id)->map(fn ($row) => [
                    'id' => (int) $row->customer_id, 'name' => $names[$row->customer_id]->name ?? '#'.$row->customer_id,
                ])->values()->all(),
            ]),
            'orderTypes' => OrderType::orderBy('sort')->orderBy('id')->get(),
            'products' => array_map(fn ($p) => ['id' => $p['id'], 'name' => $p['name'], 'price' => $p['price']], $pos['products']),
            'categories' => array_map(fn ($c) => ['id' => $c['id'], 'name' => $c['name']], $pos['categories']),
        ]);
    }

    /** Customers to put on a list, by name or phone. */
    public function customers(Request $request, CustomerDirectory $customers): JsonResponse
    {
        $q = (string) $request->query('q', '');

        return response()->json(['customers' => array_map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone], $customers->search($q, 15))]);
    }

    public function store(Request $request, SavePricelist $save): RedirectResponse
    {
        $save($this->validated($request));

        return back()->with('success', __('Price list saved.'));
    }

    public function update(Request $request, Pricelist $pricelist, SavePricelist $save): RedirectResponse
    {
        $save($this->validated($request), $pricelist);

        return back()->with('success', __('Price list saved.'));
    }

    public function destroy(Pricelist $pricelist): RedirectResponse
    {
        if (OrderType::where('pricelist_id', $pricelist->id)->exists()) {
            return back()->with('error', __('An order type uses this price list.'));
        }
        Audit::log('pricelist.deleted', $pricelist, ['name' => $pricelist->name]);
        $pricelist->delete();

        return back()->with('success', __('Price list deleted.'));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
            'items' => ['array', 'max:2000'],
            'items.*.applies_to' => ['required', Rule::in(['all', 'category', 'product'])],
            'items.*.product_id' => ['nullable', 'required_if:items.*.applies_to,product', 'integer'],
            'items.*.category_id' => ['nullable', 'required_if:items.*.applies_to,category', 'integer'],
            'items.*.min_quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.type' => ['required', Rule::in(['fixed', 'percent'])],
            'items.*.price' => ['nullable', 'required_if:items.*.type,fixed', 'numeric', 'min:0'],
            'items.*.percent' => ['nullable', 'required_if:items.*.type,percent', 'numeric', 'min:-500', 'max:100'],
            'customer_ids' => ['array'],
            'customer_ids.*' => ['integer'],
        ]);

        return [
            'list' => ['name' => $data['name'], 'is_default' => (bool) ($data['is_default'] ?? false), 'is_active' => (bool) ($data['is_active'] ?? true)],
            'items' => array_map(fn ($i) => [
                'product_id' => $i['applies_to'] === 'product' ? (int) $i['product_id'] : null,
                'category_id' => $i['applies_to'] === 'category' ? (int) $i['category_id'] : null,
                'min_quantity' => $i['min_quantity'] ?? 0,
                'type' => $i['type'],
                'fixed_price' => $i['type'] === 'fixed' ? Money::fromMajor((string) $i['price']) : 0,
                'percent' => $i['type'] === 'percent' ? $i['percent'] : 0,
            ], $data['items'] ?? []),
            'customer_ids' => array_values(array_unique(array_map('intval', $data['customer_ids'] ?? []))),
        ];
    }
}

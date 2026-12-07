<?php

namespace Modules\Serials\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Serials\Actions\ReceiveSerials;
use Modules\Serials\Models\SerialNumber;
use Modules\Serials\Models\SerialProduct;

/** Units by serial or IMEI: what is in stock, what was sold to whom, and whether it is still under warranty. */
class SerialController extends Controller
{
    public function index(Request $request, ProductCatalog $catalog): Response
    {
        $q = trim((string) $request->query('q', ''));
        $status = $request->query('status');
        $productId = $request->integer('product') ?: null;

        $units = SerialNumber::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('serial', 'like', "%{$q}%")->orWhere('order_number', $q)))
            ->when(in_array($status, ['in_stock', 'sold', 'returned'], true), fn ($w) => $w->where('status', $status))
            ->when($productId, fn ($w) => $w->where('product_id', $productId))
            ->latest('updated_at')->limit(300)->get();

        $tracked = SerialProduct::orderBy('product_id')->get();
        $products = collect($catalog->posCatalog()['products'])->map(fn ($p) => ['id' => $p['id'], 'name' => $p['name']])->values();
        $names = $products->pluck('name', 'id')->all();

        return Inertia::render('Serials::Index', [
            'units' => $units->map->toRow($names, $this->customerNames($units->pluck('customer_id')->filter()->unique()->all())),
            'tracked' => $tracked->map(fn (SerialProduct $p) => [
                'product_id' => $p->product_id, 'name' => $names[$p->product_id] ?? '#'.$p->product_id, 'warranty_months' => $p->warranty_months,
                'in_stock' => SerialNumber::where('product_id', $p->product_id)->whereIn('status', ['in_stock', 'returned'])->count(),
            ]),
            'products' => $products,
            'filters' => ['q' => $q, 'status' => $status, 'product' => $productId],
        ]);
    }

    /** Warranty check by serial: for the counter, the phone app, or a quick lookup. */
    public function lookup(Request $request, ProductCatalog $catalog): JsonResponse
    {
        $serial = trim((string) $request->validate(['serial' => ['required', 'string', 'max:64']])['serial']);
        $units = SerialNumber::where('serial', $serial)->get();
        $names = collect($catalog->findMany($units->pluck('product_id')->all()))->mapWithKeys(fn ($p) => [$p->id => $p->name])->all();

        return response()->json(['units' => $units->map->toRow($names, $this->customerNames($units->pluck('customer_id')->filter()->all()))]);
    }

    public function track(Request $request, ProductCatalog $catalog): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'warranty_months' => ['required', 'integer', 'min:0', 'max:120'],
        ]);
        abort_unless($catalog->find($data['product_id']), 422);
        $product = SerialProduct::updateOrCreate(['product_id' => $data['product_id']], ['warranty_months' => $data['warranty_months']]);
        Audit::log('serials.product_tracked', $product, $data);

        return back()->with('success', __('Saved.'));
    }

    public function untrack(int $product): RedirectResponse
    {
        SerialProduct::whereKey($product)->delete();
        Audit::log('serials.product_untracked', null, ['product_id' => $product]);

        return back()->with('success', __('Saved.'));
    }

    public function store(Request $request, ReceiveSerials $receive): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:serial_products,product_id'],
            'serials' => ['required', 'string', 'max:20000'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $result = $receive((int) $data['product_id'], preg_split('/[\r\n,]+/', $data['serials']), $data['note'] ?? null, $request->user()->id);

        return back()->with('success', __('Added :n serial numbers.', ['n' => $result['added']])
            .($result['skipped'] ? ' '.__('Already known: :list', ['list' => implode('، ', array_slice($result['skipped'], 0, 10))]) : ''));
    }

    public function update(Request $request, SerialNumber $unit): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:200'],
            'warranty_until' => ['nullable', 'date'],
        ]);
        $unit->update($data);
        Audit::log('serials.updated', $unit, $data);

        return back()->with('success', __('Saved.'));
    }

    private function customerNames(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return collect(app(CustomerDirectory::class)->findMany($ids))->mapWithKeys(fn ($c) => [$c->id => $c->name])->all();
    }
}

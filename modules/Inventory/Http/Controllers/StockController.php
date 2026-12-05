<?php

namespace Modules\Inventory\Http\Controllers;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Actions\SavePicking;
use Modules\Inventory\Actions\ValidatePicking;
use Modules\Inventory\Models\Picking;
use Modules\Inventory\Models\ReorderRule;
use Modules\Inventory\Models\StockLocation;
use Modules\Inventory\Models\StockMove;
use Modules\Inventory\Models\StockQuant;
use Modules\Inventory\Services\LowStock;
use Modules\Inventory\Services\StockLedger;

class StockController extends Controller
{
    public function index(Request $request, ProductCatalog $catalog, LowStock $lowStock): Response
    {
        $locations = StockLocation::internal()->where('is_active', true)->orderBy('id')->get(['id', 'name']);
        $location = $locations->firstWhere('id', $request->integer('location')) ?? $locations->first();
        $low = $request->boolean('low');

        if ($low) {
            $items = array_values($catalog->findMany(array_column($lowStock->forLocation($location->id), 'product_id')));
            $page = new LengthAwarePaginator($items, count($items), max(1, count($items)));
        } else {
            $page = $catalog->paginate($request->string('q')->toString() ?: null, null, 30, stockableOnly: true);
        }
        $ids = collect($page->items())->pluck('id');
        $onHand = StockQuant::where('location_id', $location->id)->whereIn('product_id', $ids)->pluck('quantity', 'product_id');
        $rules = ReorderRule::where('location_id', $location->id)->whereIn('product_id', $ids)->get()->keyBy('product_id');

        return Inertia::render('Inventory::Stock', [
            'products' => $page->through(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'uom' => $p->uom,
                'cost' => $p->cost,
                'on_hand' => (string) ($onHand[$p->id] ?? '0'),
                'value' => Money::divRound($p->cost * Money::fromMajor((string) ($onHand[$p->id] ?? '0'), 3), 1000),
                'min' => isset($rules[$p->id]) ? (string) $rules[$p->id]->min_quantity : null,
                'max' => isset($rules[$p->id]) && $rules[$p->id]->max_quantity !== null ? (string) $rules[$p->id]->max_quantity : null,
            ]),
            'filters' => ['q' => $request->query('q'), 'low' => $low, 'location' => $location->id],
            'locations' => $locations,
            'lowCount' => count($lowStock->forLocation($location->id)),
            'totalValue' => $this->value($location->id, $catalog),
        ]);
    }

    public function moves(Request $request): Response
    {
        $moves = StockMove::with(['from:id,name,type', 'to:id,name,type', 'user:id,name'])
            ->when($request->integer('product'), fn ($q, $p) => $q->where('product_id', $p))
            ->latest('done_at')->latest('id')
            ->paginate(50)
            ->withQueryString();
        $names = app(ProductCatalog::class)->findMany($moves->getCollection()->pluck('product_id')->all());

        return Inertia::render('Inventory::Moves', [
            'moves' => $moves->through(fn (StockMove $m) => [
                'id' => $m->id,
                'product' => $names[$m->product_id]?->name ?? '#'.$m->product_id,
                'quantity' => (string) $m->quantity,
                'from' => $m->from->name,
                'to' => $m->to->name,
                'direction' => $m->to->type === 'internal' && $m->from->type === 'internal' ? 'other' : ($m->to->type === 'internal' ? 'in' : ($m->from->type === 'internal' ? 'out' : 'other')),
                'reference' => $m->reference,
                'reason' => $m->reason,
                'user' => $m->user?->name,
                'done_at' => $m->done_at->toIso8601String(),
            ]),
            'filters' => $request->only('product'),
        ]);
    }

    /** Products for document lines (JSON). */
    public function products(Request $request, ProductCatalog $catalog): JsonResponse
    {
        $page = $catalog->paginate($request->string('q')->toString() ?: null, null, 20, stockableOnly: true);

        return response()->json(['products' => collect($page->items())->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'uom' => $p->uom, 'cost' => $p->cost])]);
    }

    /** Set the counted quantity of one product: the difference is moved to or from "Inventory adjustment". */
    public function adjust(Request $request, int $product, StockLedger $ledger, ProductCatalog $catalog): RedirectResponse
    {
        $data = $request->validate([
            'counted' => ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
            'reason' => ['nullable', 'string', 'max:255'],
            'location_id' => ['nullable', 'integer'],
        ]);
        $item = $catalog->find($product);
        abort_unless($item?->tracksStock(), 404);

        $shelf = isset($data['location_id']) ? StockLocation::internal()->findOrFail($data['location_id']) : StockLocation::main();
        $adjustment = StockLocation::ofType('adjustment');
        $diff = Money::fromMajor($data['counted'], 3) - Money::fromMajor($ledger->onHand($product, $shelf), 3);
        if ($diff !== 0) {
            $ledger->move($product, $diff > 0 ? $adjustment : $shelf, $diff > 0 ? $shelf : $adjustment, Money::toMajor(abs($diff), 3), [
                'type' => 'adjustment', 'reason' => $data['reason'] ?? null, 'unit_cost' => $item->cost,
            ]);
            Audit::log('stock.adjusted', null, ['product_id' => $product, 'location_id' => $shelf->id, 'difference' => Money::toMajor($diff, 3), 'reason' => $data['reason'] ?? null]);
        }

        return back()->with('success', __('Stock updated.'));
    }

    /** Quick receipt of one product (a one-line receipt document, validated at once). */
    public function receive(Request $request, int $product, SavePicking $save, ValidatePicking $validate, ProductCatalog $catalog): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'unit_cost' => ['nullable', 'regex:/^\d+(\.\d+)?$/'],
            'reference' => ['nullable', 'string', 'max:64'],
            'location_id' => ['nullable', 'integer'],
        ]);
        $item = $catalog->find($product);
        abort_unless($item?->tracksStock(), 404);

        $picking = $save(null, [
            'type' => Picking::RECEIPT,
            'to_location_id' => $data['location_id'] ?? StockLocation::main()->id,
            'reference' => $data['reference'] ?? null,
            'lines' => [['product_id' => $product, 'quantity' => $data['quantity'], 'unit_cost' => isset($data['unit_cost']) ? Money::fromMajor($data['unit_cost']) : $item->cost]],
        ], $request->user());
        $validate($picking, $request->user());

        return back()->with('success', __('Stock updated.'));
    }

    public function reorder(Request $request, int $product): RedirectResponse
    {
        $data = $request->validate([
            'location_id' => ['required', 'integer', 'exists:stock_locations,id'],
            'min_quantity' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
            'max_quantity' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
        ]);
        if (blank($data['min_quantity'] ?? null)) {
            ReorderRule::where('product_id', $product)->where('location_id', $data['location_id'])->delete();
        } else {
            ReorderRule::updateOrCreate(['product_id' => $product, 'location_id' => $data['location_id']], [
                'min_quantity' => $data['min_quantity'], 'max_quantity' => $data['max_quantity'] ?? null,
            ]);
        }

        return back()->with('success', __('Reorder level saved.'));
    }

    private function value(int $locationId, ProductCatalog $catalog): int
    {
        $quants = StockQuant::where('location_id', $locationId)->where('quantity', '!=', 0)->pluck('quantity', 'product_id');
        $products = $catalog->findMany($quants->keys()->all());
        $total = 0;
        foreach ($quants as $productId => $qty) {
            $total += Money::divRound(($products[$productId]?->cost ?? 0) * Money::fromMajor((string) $qty, 3), 1000);
        }

        return $total;
    }
}

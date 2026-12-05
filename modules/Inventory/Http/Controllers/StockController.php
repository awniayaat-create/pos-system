<?php

namespace Modules\Inventory\Http\Controllers;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Models\StockLocation;
use Modules\Inventory\Models\StockMove;
use Modules\Inventory\Models\StockQuant;
use Modules\Inventory\Services\StockLedger;

class StockController extends Controller
{
    public function index(Request $request, ProductCatalog $catalog): Response
    {
        $shelf = StockLocation::main();
        $page = $catalog->paginate($request->string('q')->toString() ?: null, null, 30, stockableOnly: true);
        $onHand = StockQuant::where('location_id', $shelf->id)->whereIn('product_id', collect($page->items())->pluck('id'))->pluck('quantity', 'product_id');

        return Inertia::render('Inventory::Stock', [
            'products' => $page->through(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'uom' => $p->uom,
                'cost' => $p->cost,
                'on_hand' => (string) ($onHand[$p->id] ?? '0'),
                'value' => Money::divRound($p->cost * Money::fromMajor((string) ($onHand[$p->id] ?? '0'), 3), 1000),
            ]),
            'filters' => $request->only('q'),
            'location' => $shelf->name,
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
                'direction' => $m->to->type === 'internal' ? 'in' : ($m->from->type === 'internal' ? 'out' : 'other'),
                'reference' => $m->reference,
                'reason' => $m->reason,
                'user' => $m->user?->name,
                'done_at' => $m->done_at->toIso8601String(),
            ]),
            'filters' => $request->only('product'),
        ]);
    }

    /** Set the counted quantity: the difference is moved to or from "Inventory adjustment". */
    public function adjust(Request $request, int $product, StockLedger $ledger, ProductCatalog $catalog): RedirectResponse
    {
        $data = $request->validate(['counted' => ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'], 'reason' => ['nullable', 'string', 'max:255']]);
        $item = $catalog->find($product);
        abort_unless($item?->tracksStock(), 404);

        $shelf = StockLocation::main();
        $adjustment = StockLocation::ofType('adjustment');
        $diff = Money::fromMajor($data['counted'], 3) - Money::fromMajor($ledger->onHand($product, $shelf), 3);
        if ($diff !== 0) {
            $qty = Money::toMajor(abs($diff), 3);
            $ledger->move($product, $diff > 0 ? $adjustment : $shelf, $diff > 0 ? $shelf : $adjustment, $qty, [
                'type' => 'adjustment', 'reason' => $data['reason'] ?? null, 'unit_cost' => $item->cost,
            ]);
            Audit::log('stock.adjusted', null, ['product_id' => $product, 'difference' => Money::toMajor($diff, 3), 'reason' => $data['reason'] ?? null]);
        }

        return back()->with('success', __('Stock updated.'));
    }

    /** Goods received from a supplier. */
    public function receive(Request $request, int $product, StockLedger $ledger, ProductCatalog $catalog): RedirectResponse
    {
        $data = $request->validate(['quantity' => ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/', 'not_in:0,0.0,0.00,0.000'], 'reference' => ['nullable', 'string', 'max:64']]);
        $item = $catalog->find($product);
        abort_unless($item?->tracksStock(), 404);

        $ledger->move($product, StockLocation::ofType('supplier'), StockLocation::main(), $data['quantity'], [
            'type' => 'receipt', 'reference' => $data['reference'] ?? null, 'unit_cost' => $item->cost,
        ]);

        return back()->with('success', __('Stock updated.'));
    }
}

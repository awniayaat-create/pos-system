<?php

namespace Modules\Inventory\Http\Controllers;

use App\Core\Hooks\Hooks;
use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Actions\ScanCount;
use Modules\Inventory\Actions\StartCount;
use Modules\Inventory\Actions\ValidateCount;
use Modules\Inventory\Contracts\StockOperations;
use Modules\Inventory\Models\StockCount;
use Modules\Inventory\Models\StockLocation;
use Modules\Inventory\Models\StockQuant;

/**
 * The warehouse app on a phone (/stock-app): look a product up, count a shelf and receive goods by scanning
 * barcodes with the camera or a Bluetooth scanner. Modules add modes through the `stock_app.modes` hook.
 */
class StockAppController extends Controller
{
    public function __construct(private ProductCatalog $catalog) {}

    public function show(Request $request, Hooks $hooks): Response
    {
        return Inertia::render('Inventory::StockApp', [
            'locations' => StockLocation::internal()->orderBy('id')->get(['id', 'name']),
            'counts' => StockCount::with('location:id,name')->where('state', 'draft')->latest('id')->limit(20)->get()
                ->map(fn (StockCount $c) => ['id' => $c->id, 'number' => $c->number, 'location' => $c->location?->name, 'location_id' => $c->location_id]),
            'suppliers' => app(StockOperations::class)->suppliers(),
            'canAdjust' => $request->user()->hasPermission('stock.adjust'),
            'modes' => $hooks->filter('stock_app.modes', [], $request->user()),
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $code = trim((string) $request->validate(['code' => ['required', 'string', 'max:64']])['code']);
        $hit = $this->catalog->lookupBarcode($code);
        if (! $hit) {
            $match = collect($this->catalog->posCatalog()['products'])->first(fn ($p) => ($p['sku'] ?? null) === $code);
            $hit = $match ? ['product' => $this->catalog->find($match['id']), 'quantity' => '1'] : null;
        }
        if (! $hit) {
            return response()->json(['message' => __('Unknown barcode')], 404);
        }
        $p = $hit['product'];
        $names = StockLocation::internal()->pluck('name', 'id');

        return response()->json([
            'product' => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'uom' => $p->uom, 'price' => $p->price, 'cost' => $p->cost, 'tracks_stock' => $p->tracksStock()],
            'quantity' => $hit['quantity'],
            'on_hand' => StockQuant::where('product_id', $p->id)->whereIn('location_id', $names->keys())->get()
                ->map(fn ($q) => ['location_id' => $q->location_id, 'location' => $names[$q->location_id] ?? '', 'quantity' => (string) (float) $q->quantity])->values(),
        ]);
    }

    public function startCount(Request $request, StartCount $start): JsonResponse
    {
        $location = StockLocation::internal()->findOrFail($request->validate(['location_id' => ['required', 'integer']])['location_id']);
        $count = $start($location, $request->user(), [], __('Counted with the warehouse app'));

        return response()->json(['count' => ['id' => $count->id, 'number' => $count->number, 'location' => $location->name, 'location_id' => $location->id]], 201);
    }

    public function count(StockCount $count): JsonResponse
    {
        $products = $this->catalog->findMany($count->lines->pluck('product_id')->all());

        return response()->json(['lines' => $count->lines->map(fn ($l) => [
            'product_id' => $l->product_id, 'name' => $products[$l->product_id]->name ?? '#'.$l->product_id,
            'expected' => (string) (float) $l->expected, 'counted' => $l->counted === null ? null : (string) (float) $l->counted,
        ])]);
    }

    public function scan(Request $request, StockCount $count, ScanCount $scan): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'quantity' => ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
            'mode' => ['required', 'in:add,set'],
        ]);

        return response()->json(['line' => $scan($count, (int) $data['product_id'], $data['quantity'], $data['mode'])]);
    }

    public function validateCount(Request $request, StockCount $count, ValidateCount $validate): JsonResponse
    {
        abort_unless($count->state === 'draft', 422);
        $result = $validate($count, $request->user());

        return response()->json(['changed' => $result['lines']]);
    }

    public function receive(Request $request, StockOperations $stock): JsonResponse
    {
        $data = $request->validate([
            'location_id' => ['required', 'integer'],
            'supplier_id' => ['nullable', 'integer'],
            'reference' => ['nullable', 'string', 'max:64'],
            'lines' => ['required', 'array', 'min:1', 'max:300'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
        ]);
        $products = $this->catalog->findMany(array_map(fn ($l) => (int) $l['product_id'], $data['lines']));
        $lines = array_map(fn ($l) => ['product_id' => (int) $l['product_id'], 'quantity' => $l['quantity'], 'unit_cost' => $products[(int) $l['product_id']]->cost ?? 0], $data['lines']);
        $number = $stock->receive($lines, (int) $data['location_id'], $data['supplier_id'] ?? null, $data['reference'] ?: __('Warehouse app'), $request->user()->id);

        return response()->json(['receipt' => $number, 'value' => array_sum(array_map(fn ($l) => Money::divRound(Money::fromMajor($l['quantity'], 3) * $l['unit_cost'], 1000), $lines))], 201);
    }
}

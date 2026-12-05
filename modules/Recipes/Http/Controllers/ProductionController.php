<?php

namespace Modules\Recipes\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Contracts\StockOperations;
use Modules\Recipes\Models\KitchenBatch;
use Modules\Recipes\Models\Recipe;
use Modules\Recipes\Services\Kitchen;

/** Central kitchen batches and waste. */
class ProductionController extends Controller
{
    public function __construct(private Kitchen $kitchen, private ProductCatalog $catalog) {}

    public function index(StockOperations $stock): Response
    {
        $recipeProducts = $this->catalog->findMany(Recipe::pluck('product_id')->all());
        $batches = KitchenBatch::with('user:id,name')->latest('id')->limit(50)->get();
        $names = $this->catalog->findMany($batches->pluck('product_id')->all());
        $since = now()->subDays(29)->startOfDay();

        return Inertia::render('Recipes::Production', [
            'producible' => collect($recipeProducts)->filter->tracksStock()->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'uom' => $p->uom, 'cost' => $p->cost])->values(),
            'shelves' => $stock->shelves(),
            'batches' => $batches->map(fn (KitchenBatch $b) => [
                'id' => $b->id, 'kind' => $b->kind, 'name' => $names[$b->product_id]?->name ?? '#'.$b->product_id, 'uom' => $names[$b->product_id]?->uom ?? 'unit',
                'quantity' => (string) (float) $b->quantity, 'cost' => $b->cost, 'reason' => $b->reason, 'user' => $b->user?->name, 'at' => $b->created_at->toIso8601String(),
            ]),
            'waste30' => (int) KitchenBatch::where('kind', 'waste')->where('created_at', '>=', $since)->sum('cost'),
            'made30' => (int) KitchenBatch::where('kind', 'production')->where('created_at', '>=', $since)->sum('cost'),
        ]);
    }

    public function produce(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'location_id' => ['nullable', 'integer'],
        ]);
        $batch = $this->kitchen->produce((int) $data['product_id'], (string) $data['quantity'], $data['location_id'] ?? null, $request->user()->id);

        return back()->with('success', __('Made MO-:id. The ingredients left the shelf.', ['id' => $batch->id]));
    }

    public function waste(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'location_id' => ['nullable', 'integer'],
            'reason' => ['required', 'string', 'max:150'],
        ]);
        $this->kitchen->waste((int) $data['product_id'], (string) $data['quantity'], $data['location_id'] ?? null, $data['reason'], $request->user()->id);

        return back()->with('success', __('Waste recorded.'));
    }
}

<?php

namespace Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Actions\StartCount;
use Modules\Inventory\Actions\ValidateCount;
use Modules\Inventory\Models\StockCount;
use Modules\Inventory\Models\StockLocation;

/** Counting the shelves. */
class CountController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Inventory::Counts/Index', [
            'counts' => StockCount::with(['location:id,name', 'user:id,name'])->withCount('lines')->latest('id')->paginate(30),
            'locations' => StockLocation::internal()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, StartCount $start): RedirectResponse
    {
        $data = $request->validate(['location_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:255']]);
        $count = $start(StockLocation::internal()->findOrFail($data['location_id']), $request->user(), null, $data['note'] ?? null);

        return redirect()->route('admin.counts.show', $count);
    }

    public function show(StockCount $count, ProductCatalog $catalog): Response
    {
        $count->load(['lines', 'location:id,name', 'user:id,name']);
        $products = $catalog->findMany($count->lines->pluck('product_id')->all());

        return Inertia::render('Inventory::Counts/Show', [
            'count' => $count->only(['id', 'number', 'state', 'note', 'created_at', 'done_at']) + ['location' => $count->location->name, 'user' => $count->user?->name],
            'lines' => $count->lines->map(fn ($l) => [
                'id' => $l->id,
                'product_id' => $l->product_id,
                'name' => $products[$l->product_id]?->name ?? '#'.$l->product_id,
                'sku' => $products[$l->product_id]?->sku,
                'barcodes' => $products[$l->product_id]?->barcodes ?? [],
                'uom' => $products[$l->product_id]?->uom,
                'cost' => $products[$l->product_id]?->cost ?? 0,
                'expected' => (string) (float) $l->expected,
                'counted' => $l->counted === null ? null : (string) (float) $l->counted,
            ])->sortBy('name')->values(),
        ]);
    }

    /** Save typed quantities (an empty value means "not counted"). */
    public function update(Request $request, StockCount $count): RedirectResponse
    {
        abort_unless($count->state === 'draft', 422);
        $data = $request->validate([
            'lines' => ['required', 'array'],
            'lines.*.id' => ['required', 'integer'],
            'lines.*.counted' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
        ]);
        foreach ($data['lines'] as $line) {
            $count->lines()->whereKey($line['id'])->update(['counted' => $line['counted'] ?? null]);
        }
        if ($request->boolean('validate')) {
            $result = app(ValidateCount::class)($count, $request->user());

            return back()->with('success', __('Count applied: :lines products changed.', ['lines' => $result['lines']]));
        }

        return back()->with('success', __('Count saved.'));
    }

    public function cancel(StockCount $count): RedirectResponse
    {
        abort_unless($count->state === 'draft', 422);
        $count->update(['state' => 'cancelled']);

        return redirect()->route('admin.counts.index');
    }
}

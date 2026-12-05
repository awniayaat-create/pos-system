<?php

namespace Modules\Inventory\Http\Controllers;

use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Actions\SavePicking;
use Modules\Inventory\Actions\ValidatePicking;
use Modules\Inventory\Models\Picking;
use Modules\Inventory\Models\StockLocation;
use Modules\Inventory\Models\Supplier;

/** Receipts from suppliers and transfers between locations. */
class PickingController extends Controller
{
    public function index(Request $request): Response
    {
        $type = $request->query('type') === Picking::TRANSFER ? Picking::TRANSFER : Picking::RECEIPT;

        return Inertia::render('Inventory::Pickings/Index', [
            'type' => $type,
            'pickings' => Picking::with(['supplier:id,name', 'from:id,name', 'to:id,name', 'user:id,name'])->withCount('lines')
                ->where('type', $type)
                ->when($request->query('state'), fn ($q, $s) => $q->where('state', $s))
                ->latest('id')->paginate(30)->withQueryString(),
            'filters' => $request->only('state'),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form(new Picking(['type' => $request->query('type') === Picking::TRANSFER ? Picking::TRANSFER : Picking::RECEIPT, 'state' => 'draft']));
    }

    public function edit(Picking $picking): Response
    {
        return $this->form($picking->load('lines'));
    }

    public function store(Request $request, SavePicking $save): RedirectResponse
    {
        $picking = $save(null, $this->validated($request), $request->user());

        return $this->after($request, $picking);
    }

    public function update(Request $request, Picking $picking, SavePicking $save): RedirectResponse
    {
        $save($picking, $this->validated($request, $picking->type), $request->user());

        return $this->after($request, $picking);
    }

    public function validatePicking(Request $request, Picking $picking, ValidatePicking $validate): RedirectResponse
    {
        $validate($picking, $request->user());

        return redirect()->route('admin.pickings.edit', $picking)->with('success', __('Stock updated.'));
    }

    public function cancel(Picking $picking): RedirectResponse
    {
        abort_unless($picking->isDraft(), 422, __('Only drafts can be cancelled.'));
        $picking->update(['state' => 'cancelled']);

        return redirect()->route('admin.pickings.index', ['type' => $picking->type])->with('success', __('Cancelled.'));
    }

    private function after(Request $request, Picking $picking): RedirectResponse
    {
        if ($request->boolean('validate')) {
            app(ValidatePicking::class)($picking, $request->user());

            return redirect()->route('admin.pickings.edit', $picking)->with('success', __('Stock updated.'));
        }

        return redirect()->route('admin.pickings.edit', $picking)->with('success', __('Draft saved.'));
    }

    private function form(Picking $picking): Response
    {
        $products = app(ProductCatalog::class)->findMany($picking->lines?->pluck('product_id')->all() ?? []);

        return Inertia::render('Inventory::Pickings/Form', [
            'picking' => $picking->exists ? $picking->load(['supplier:id,name', 'from:id,name', 'to:id,name', 'user:id,name']) : $picking,
            'lines' => ($picking->lines ?? collect())->map(fn ($l) => [
                'product_id' => $l->product_id,
                'name' => $products[$l->product_id]?->name ?? '#'.$l->product_id,
                'uom' => $products[$l->product_id]?->uom,
                'quantity' => (string) (float) $l->quantity,
                'unit_cost' => Money::toMajor($l->unit_cost),
                'lot_code' => $l->lot_code,
                'expires_on' => $l->expires_on ? substr((string) $l->expires_on, 0, 10) : null,
            ])->values(),
            'locations' => StockLocation::internal()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function validated(Request $request, ?string $type = null): array
    {
        $type ??= $request->input('type');
        $data = $request->validate([
            'type' => [$type ? 'nullable' : 'required', Rule::in([Picking::RECEIPT, Picking::TRANSFER])],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'from_location_id' => [$type === Picking::TRANSFER ? 'required' : 'nullable', 'exists:stock_locations,id'],
            'to_location_id' => ['required', 'exists:stock_locations,id'],
            'reference' => ['nullable', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:2000'],
            'lines' => ['array'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.quantity' => ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'lines.*.unit_cost' => ['nullable', 'regex:/^\d+(\.\d+)?$/'],
            'lines.*.lot_code' => ['nullable', 'string', 'max:40'],
            'lines.*.expires_on' => ['nullable', 'date'],
        ]);
        $data['type'] = $type;
        $data['lines'] = array_map(fn ($l) => ['product_id' => (int) $l['product_id'], 'quantity' => $l['quantity'], 'unit_cost' => Money::fromMajor($l['unit_cost'] ?? '0'), 'lot_code' => $l['lot_code'] ?? null, 'expires_on' => $l['expires_on'] ?? null], $data['lines'] ?? []);

        return $data;
    }
}

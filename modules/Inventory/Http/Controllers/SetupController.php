<?php

namespace Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Inventory\Models\StockLocation;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Models\Warehouse;
use Modules\Sessions\Contracts\PosSessions;

/** Warehouses, locations, suppliers, and which location each register sells from. */
class SetupController extends Controller
{
    public function index(PosSessions $sessions): Response
    {
        $mapping = DB::table('stock_register_locations')->pluck('location_id', 'pos_config_id');
        $main = StockLocation::main()->id;

        return Inertia::render('Inventory::Setup', [
            'locations' => StockLocation::internal()->with('warehouse:id,name')->orderBy('id')->get(),
            'warehouses' => Warehouse::orderBy('id')->get(['id', 'name', 'code']),
            'suppliers' => Supplier::orderBy('name')->get(),
            'registers' => array_map(fn ($r) => ['id' => $r['config']->id, 'name' => $r['config']->name, 'location_id' => $mapping[$r['config']->id] ?? $main], $sessions->registers(false)),
        ]);
    }

    public function storeLocation(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'warehouse_id' => ['nullable', 'exists:warehouses,id'], 'warehouse_name' => ['nullable', 'string', 'max:120']]);
        $warehouseId = $data['warehouse_id'] ?? null;
        if (! $warehouseId && filled($data['warehouse_name'] ?? null)) {
            $warehouseId = Warehouse::create(['name' => $data['warehouse_name'], 'code' => 'W'.(Warehouse::count() + 1)])->id;
        }
        StockLocation::create(['name' => $data['name'], 'warehouse_id' => $warehouseId ?? Warehouse::value('id'), 'type' => 'internal']);

        return back()->with('success', __('Location saved.'));
    }

    public function updateLocation(Request $request, StockLocation $location): RedirectResponse
    {
        abort_unless($location->isInternal(), 404);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'is_active' => ['boolean']]);
        if (! ($data['is_active'] ?? true) && $location->id === StockLocation::main()->id) {
            return back()->withErrors(['is_active' => __('The main location stays active.')]);
        }
        $location->update($data);

        return back()->with('success', __('Location saved.'));
    }

    public function saveSupplier(Request $request, ?Supplier $supplier = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ]);
        $supplier?->exists ? $supplier->update($data) : Supplier::create($data);

        return back()->with('success', __('Supplier saved.'));
    }

    public function registers(Request $request): RedirectResponse
    {
        $data = $request->validate(['registers' => ['array'], 'registers.*' => ['integer', 'exists:stock_locations,id']]);
        foreach ($data['registers'] ?? [] as $configId => $locationId) {
            DB::table('stock_register_locations')->updateOrInsert(['pos_config_id' => (int) $configId], ['location_id' => $locationId]);
        }

        return back()->with('success', __('Saved.'));
    }
}

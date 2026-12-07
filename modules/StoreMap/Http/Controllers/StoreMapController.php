<?php

namespace Modules\StoreMap\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\StoreMap\Actions\SaveAreaLayout;
use Modules\StoreMap\Models\Area;
use Modules\StoreMap\Models\Fixture;
use Modules\StoreMap\Services\StoreMapData;

/** The store map: where every product sits, in 3D (staff) and the shelves editor (managers). */
class StoreMapController extends Controller
{
    public function show(Request $request, StoreMapData $data): Response
    {
        return Inertia::render('StoreMap::Viewer', [
            'map' => $data->all(),
            'canManage' => $request->user()->hasPermission('storemap.manage'),
            'focus' => $request->integer('product') ?: null,
        ]);
    }

    /** The same map as JSON, for the cashier screen and the warehouse app. */
    public function data(StoreMapData $data): JsonResponse
    {
        return response()->json($data->all());
    }

    /** A scanned barcode, or a name / SKU typed: the matching products. */
    public function find(Request $request, ProductCatalog $catalog, StoreMapData $data): JsonResponse
    {
        $q = trim((string) $request->validate(['q' => ['required', 'string', 'max:80']])['q']);
        $hit = $catalog->lookupBarcode($q);
        $ids = $hit ? [(int) data_get($hit, 'product.id')] : collect($catalog->paginate($q, null, 12)->items())->map(fn ($p) => $p->id)->all();

        return response()->json(['products' => array_values($data->products($ids))]);
    }

    public function editor(StoreMapData $data): Response
    {
        return Inertia::render('StoreMap::Editor', ['map' => $data->all(), 'kinds' => Fixture::KINDS]);
    }

    public function saveArea(Request $request, ?Area $area = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'cols' => ['required', 'integer', 'min:6', 'max:80'],
            'rows' => ['required', 'integer', 'min:6', 'max:60'],
        ]);
        $area ??= new Area(['sort' => (int) Area::max('sort') + 1]);
        $area->fill($data)->save();

        return back()->with('success', __('Saved.'));
    }

    public function deleteArea(Area $area): RedirectResponse
    {
        $area->delete();
        Audit::log('storemap.area_deleted', null, ['name' => $area->name]);

        return back()->with('success', __('Deleted.'));
    }

    public function saveLayout(Request $request, Area $area, SaveAreaLayout $save): RedirectResponse
    {
        $data = $request->validate([
            'fixtures' => ['present', 'array', 'max:300'],
            'fixtures.*.id' => ['nullable', 'integer'],
            'fixtures.*.code' => ['required', 'string', 'max:20'],
            'fixtures.*.kind' => ['required', Rule::in(Fixture::KINDS)],
            'fixtures.*.x' => ['required', 'integer', 'min:0'],
            'fixtures.*.y' => ['required', 'integer', 'min:0'],
            'fixtures.*.w' => ['required', 'integer', 'min:1', 'max:30'],
            'fixtures.*.h' => ['required', 'integer', 'min:1', 'max:30'],
            'fixtures.*.rotation' => ['required', Rule::in([0, 90, 180, 270])],
            'fixtures.*.levels' => ['required', 'integer', 'min:1', 'max:8'],
            'fixtures.*.bays' => ['nullable', 'integer', 'min:0', 'max:40'],
            'fixtures.*.slots' => ['nullable', 'array', 'max:320'],
            'fixtures.*.slots.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'fixtures.*.slots.*.level' => ['required', 'integer', 'min:1'],
            'fixtures.*.slots.*.position' => ['required', 'integer', 'min:1'],
            'fixtures.*.slots.*.min_quantity' => ['nullable', 'numeric', 'min:0'],
        ]);
        $save($area, array_map(fn ($f) => $f + ['bays' => 0], $data['fixtures']));

        return back()->with('success', __('Store map saved.'));
    }
}

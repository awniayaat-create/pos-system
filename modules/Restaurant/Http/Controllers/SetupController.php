<?php

namespace Modules\Restaurant\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Restaurant\Models\Floor;
use Modules\Restaurant\Models\Option;
use Modules\Restaurant\Models\OptionGroup;
use Modules\Restaurant\Models\Station;
use Modules\Restaurant\Models\Table;
use Modules\Sessions\Contracts\PosSessions;

/** Back office: floors and tables, kitchen stations, product options. */
class SetupController extends Controller
{
    // ---- floors & tables ----
    public function floors(PosSessions $sessions): Response
    {
        return Inertia::render('Restaurant::Floors', [
            'floors' => Floor::with('tables')->orderBy('sort')->orderBy('id')->get()->map(fn (Floor $f) => [
                'id' => $f->id, 'name' => $f->name, 'pos_config_id' => $f->pos_config_id, 'markers' => $f->markers ?? [], 'tables' => $f->tables->map(fn (Table $t) => $t->toPos() + ['is_active' => $t->is_active])->all(),
            ]),
            'registers' => collect($sessions->registers(false))->map(fn ($r) => ['value' => $r['config']->id, 'label' => $r['config']->name])->values(),
        ]);
    }

    public function saveFloor(Request $request, ?Floor $floor = null): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'pos_config_id' => ['nullable', 'integer']]);
        $floor ??= new Floor(['sort' => (int) Floor::max('sort') + 1]);
        $floor->fill($data)->save();

        return back()->with('success', __('Saved.'));
    }

    public function deleteFloor(Floor $floor): RedirectResponse
    {
        $floor->delete();
        Audit::log('restaurant.floor_deleted', null, ['name' => $floor->name]);

        return back()->with('success', __('Deleted.'));
    }

    /** Saves the whole plan of a floor at once (positions after dragging, names, seats). */
    public function saveLayout(Request $request, Floor $floor): RedirectResponse
    {
        $data = $request->validate([
            'tables' => ['present', 'array', 'max:200'],
            'tables.*.id' => ['nullable', 'integer'],
            'tables.*.name' => ['required', 'string', 'max:40'],
            'tables.*.seats' => ['required', 'integer', 'min:1', 'max:99'],
            'tables.*.shape' => ['required', Rule::in(['square', 'round'])],
            'tables.*.x' => ['required', 'integer', 'min:0', 'max:23'],
            'tables.*.y' => ['required', 'integer', 'min:0', 'max:15'],
            'tables.*.w' => ['required', 'integer', 'min:1', 'max:8'],
            'tables.*.h' => ['required', 'integer', 'min:1', 'max:8'],
            'tables.*.is_active' => ['boolean'],
            'markers' => ['nullable', 'array', 'max:60'],
            'markers.*.type' => ['required', Rule::in(Floor::MARKER_TYPES)],
            'markers.*.label' => ['nullable', 'string', 'max:40'],
            'markers.*.x' => ['required', 'integer', 'min:0', 'max:23'],
            'markers.*.y' => ['required', 'integer', 'min:0', 'max:15'],
            'markers.*.w' => ['required', 'integer', 'min:1', 'max:12'],
            'markers.*.h' => ['required', 'integer', 'min:1', 'max:8'],
        ]);

        $keep = [];
        foreach ($data['tables'] as $row) {
            $table = ! empty($row['id']) ? $floor->tables()->find($row['id']) : null;
            $table ??= new Table(['floor_id' => $floor->id]);
            $table->fill(collect($row)->except('id')->all())->save();
            $keep[] = $table->id;
        }
        // Tables taken off the plan are switched off, so old bills keep their table name.
        $floor->tables()->whereNotIn('id', $keep)->update(['is_active' => false]);
        if ($request->has('markers')) {
            $floor->update(['markers' => array_map(fn ($m) => [
                'type' => $m['type'], 'label' => $m['label'] ?? null,
                'x' => (int) $m['x'], 'y' => (int) $m['y'], 'w' => (int) $m['w'], 'h' => (int) $m['h'],
            ], $data['markers'] ?? [])]);
        }

        return back()->with('success', __('Floor plan saved.'));
    }

    // ---- kitchen stations ----
    public function stations(ProductCatalog $catalog): Response
    {
        return Inertia::render('Restaurant::Stations', [
            'stations' => Station::orderBy('id')->get(),
            'categories' => collect($catalog->categoryNames())->map(fn ($name, $id) => ['value' => $id, 'label' => $name])->values(),
        ]);
    }

    public function saveStation(Request $request, ?Station $station = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'category_ids' => ['array'], 'category_ids.*' => ['integer'],
            'printer' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'is_active' => ['boolean'],
        ]);
        ($station ?? new Station)->fill($data)->save();

        return back()->with('success', __('Saved.'));
    }

    public function deleteStation(Station $station): RedirectResponse
    {
        $station->delete();

        return back()->with('success', __('Deleted.'));
    }

    // ---- options ----
    public function options(ProductCatalog $catalog): Response
    {
        $groups = OptionGroup::with('options')->orderBy('sort')->orderBy('id')->get();
        $productIds = $groups->flatMap(fn (OptionGroup $g) => $g->productIds())->unique()->values()->all();
        $names = collect($catalog->findMany($productIds))->map(fn ($p) => $p->name);

        return Inertia::render('Restaurant::Options', [
            'groups' => $groups->map(fn (OptionGroup $g) => [
                'id' => $g->id, 'name' => $g->name, 'min_choices' => $g->min_choices, 'max_choices' => $g->max_choices,
                'options' => $g->options->map->only(['id', 'name', 'price'])->all(),
                'products' => collect($g->productIds())->map(fn ($id) => ['id' => $id, 'name' => $names[$id] ?? '#'.$id])->all(),
            ]),
            'products' => array_map(fn ($p) => ['id' => $p['id'], 'name' => $p['name']], $catalog->posCatalog()['products']),
        ]);
    }

    public function saveOptionGroup(Request $request, ?OptionGroup $group = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'min_choices' => ['required', 'integer', 'min:0', 'max:20'],
            'max_choices' => ['required', 'integer', 'min:0', 'max:20'],
            'options' => ['required', 'array', 'min:1', 'max:50'],
            'options.*.id' => ['nullable', 'integer'],
            'options.*.name' => ['required', 'string', 'max:80'],
            'options.*.price' => ['required', 'integer', 'min:0'],
            'product_ids' => ['array'], 'product_ids.*' => ['integer'],
        ]);
        if ($data['max_choices'] > 0 && $data['min_choices'] > $data['max_choices']) {
            return back()->withErrors(['min_choices' => __('The minimum cannot be above the maximum.')]);
        }

        $group ??= new OptionGroup(['sort' => (int) OptionGroup::max('sort') + 1]);
        $group->fill(collect($data)->only(['name', 'min_choices', 'max_choices'])->all())->save();
        $keep = [];
        foreach (array_values($data['options']) as $i => $row) {
            $option = ! empty($row['id']) ? $group->options()->find($row['id']) : null;
            $option ??= new Option(['option_group_id' => $group->id]);
            $option->fill(['name' => $row['name'], 'price' => $row['price'], 'sort' => $i])->save();
            $keep[] = $option->id;
        }
        $group->options()->whereNotIn('id', $keep)->delete();
        $group->syncProducts($data['product_ids'] ?? []);

        return back()->with('success', __('Saved.'));
    }

    public function deleteOptionGroup(OptionGroup $group): RedirectResponse
    {
        $group->delete();

        return back()->with('success', __('Deleted.'));
    }
}

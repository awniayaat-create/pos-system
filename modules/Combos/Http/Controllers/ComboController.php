<?php

namespace Modules\Combos\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Combos\Actions\SaveCombo;
use Modules\Combos\Models\ComboGroup;

class ComboController extends Controller
{
    public function index(ProductCatalog $catalog): Response
    {
        $pos = $catalog->posCatalog();
        $groups = ComboGroup::with('items')->orderBy('sort')->orderBy('id')->get()->groupBy('product_id');

        return Inertia::render('Combos::Index', [
            'combos' => $groups->map(fn ($g, $productId) => ['product_id' => (int) $productId, 'groups' => $g->map->toPos()->values()->all()])->values()->all(),
            'products' => array_map(fn ($p) => ['id' => $p['id'], 'name' => $p['name'], 'price' => $p['price']], $pos['products']),
        ]);
    }

    /** Saves a combo's groups and items (the combo product itself is made in the catalog). */
    public function update(Request $request, int $product, ProductCatalog $catalog, SaveCombo $save): RedirectResponse
    {
        abort_unless($catalog->find($product), 404);
        $data = $request->validate([
            'groups' => ['required', 'array', 'min:1', 'max:10'],
            'groups.*.name' => ['required', 'string', 'max:80'],
            'groups.*.items' => ['required', 'array', 'min:1', 'max:60'],
            'groups.*.items.*.product_id' => ['required', 'integer', 'not_in:'.$product],
            'groups.*.items.*.extra_price' => ['nullable', 'numeric', 'min:0'],
        ]);
        $known = $catalog->findMany(collect($data['groups'])->pluck('items')->flatten(1)->pluck('product_id')->map(fn ($id) => (int) $id)->all());

        $save($product, $data['groups'], $known);

        return back()->with('success', __('Combo saved.'));
    }

    public function destroy(int $product, SaveCombo $save): RedirectResponse
    {
        $save($product, []);

        return back()->with('success', __('Combo deleted.'));
    }
}

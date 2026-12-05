<?php

namespace Modules\Recipes\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Catalog\Data\ProductData;
use Modules\Recipes\Models\Recipe;
use Modules\Recipes\Services\RecipeBook;

/** Recipes and food cost: what each dish costs from its ingredients, against its price. */
class RecipeController extends Controller
{
    public function __construct(private RecipeBook $book, private ProductCatalog $catalog) {}

    public function index(Request $request): Response
    {
        $recipes = Recipe::withCount('lines')->get();
        $products = $this->catalog->findMany($recipes->pluck('product_id')->all());
        $target = (float) $request->query('target', 35);

        $rows = $recipes->map(function (Recipe $r) use ($products, $target) {
            $p = $products[$r->product_id] ?? null;
            if (! $p) {
                return null;
            }
            $cost = $this->book->cost($r->product_id) ?? 0;
            $foodCost = $p->price > 0 ? round($cost * 100 / $p->price, 1) : null;

            return [
                'product_id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'type' => $p->type, 'uom' => $p->uom,
                'price' => $p->price, 'cost' => $cost, 'margin' => $p->price - $cost, 'food_cost' => $foodCost,
                'over' => $foodCost !== null && $foodCost > $target, 'lines' => $r->lines_count, 'yield' => (string) (float) $r->yield,
            ];
        })->filter()->sortByDesc('food_cost')->values();

        return Inertia::render('Recipes::Index', [
            'rows' => $rows,
            'target' => $target,
            'canManage' => $request->user()->hasPermission('recipes.manage'),
        ]);
    }

    /** Products to pick from (dishes to give a recipe, ingredients to put in one). */
    public function products(Request $request): JsonResponse
    {
        $page = $this->catalog->paginate($request->query('q'), null, 15);

        return response()->json(array_map(fn (ProductData $p) => [
            'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'uom' => $p->uom, 'cost' => $p->cost, 'price' => $p->price, 'stockable' => $p->tracksStock(),
        ], $page->items()));
    }

    public function show(int $product): JsonResponse
    {
        $p = $this->catalog->find($product) ?? abort(404);
        $recipe = Recipe::with('lines')->where('product_id', $product)->first();
        $components = $this->catalog->findMany($recipe?->lines->pluck('component_id')->all() ?? []);

        return response()->json([
            'product' => ['id' => $p->id, 'name' => $p->name, 'price' => $p->price, 'uom' => $p->uom, 'stockable' => $p->tracksStock()],
            'yield' => $recipe ? (string) (float) $recipe->yield : '1',
            'note' => $recipe?->note,
            'lines' => $recipe ? $recipe->lines->map(fn ($l) => [
                'component_id' => $l->component_id, 'name' => $components[$l->component_id]?->name ?? '#'.$l->component_id,
                'uom' => $components[$l->component_id]?->uom ?? 'unit', 'cost' => $components[$l->component_id]?->cost ?? 0,
                'quantity' => (string) (float) $l->quantity, 'waste_percent' => (string) (float) $l->waste_percent,
            ])->values() : [],
        ]);
    }

    public function store(Request $request, int $product): RedirectResponse
    {
        abort_unless($this->catalog->find($product), 404);
        $data = $request->validate([
            'yield' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:60'],
            'lines.*.component_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'lines.*.waste_percent' => ['nullable', 'numeric', 'between:0,90'],
        ]);
        $this->book->save($product, (string) $data['yield'], $data['lines'], $data['note'] ?? null);

        return back()->with('success', __('Recipe saved: the dish now takes its ingredients from stock.'));
    }

    public function destroy(int $product): RedirectResponse
    {
        $this->book->delete($product);

        return back()->with('success', __('Recipe removed.'));
    }
}

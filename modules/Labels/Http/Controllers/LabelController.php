<?php

namespace Modules\Labels\Http\Controllers;

use App\Core\Audit\Audit;
use App\Core\Hooks\Hooks;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Labels\Actions\AssignBarcodes;
use Modules\Labels\Models\LabelTemplate;
use Modules\Labels\Support\LabelItems;

/** The print page: pick products, a template, and print on a label printer or A4 stickers. */
class LabelController extends Controller
{
    public function __construct(private ProductCatalog $catalog, private LabelItems $items, private Hooks $hooks) {}

    public function index(Request $request): Response
    {
        $props = [
            'templates' => LabelTemplate::orderByDesc('is_default')->orderBy('name')->get()->map->toRow(),
            'categories' => collect($this->catalog->categoryNames())->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values(),
            'company' => Setting::get('company.name'),
            'scale' => ['mode' => Setting::get('catalog.scale_mode', 'weight')],
            'bridge' => ['url' => Setting::get('hardware.bridge_url'), 'token' => Setting::get('hardware.bridge_token') ?: null],
            'canDesign' => $request->user()->can('labels.design'),
            // ?products=12:3,15:1 or ?source=purchase&id=7 (from other pages)
            'initial' => $this->initial($request),
        ];

        return Inertia::render('Labels::Index', $this->hooks->filter('labels.bootstrap', $props));
    }

    /** Products to add: a search, a category, price changes since a day, or a list of ids. */
    public function products(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer'],
            'changed_since' => ['nullable', 'date'],
        ]);
        $categories = $this->catalog->categoryNames();

        if (! empty($data['changed_since'])) {
            $since = CarbonImmutable::parse($data['changed_since'], config('pos.timezone', 'UTC'))->startOfDay()->utc();
            $products = $this->catalog->priceChangedSince($since);
        } else {
            $page = $this->catalog->paginate($data['search'] ?? null, $data['category'] ?? null, ! empty($data['category']) ? 500 : 25);
            $products = $page->items();
        }

        return response()->json([
            'products' => collect($products)->filter(fn ($p) => $p->type !== 'service')->map(fn ($p) => $this->items->row($p, $categories))->values(),
        ]);
    }

    public function assignBarcodes(Request $request, AssignBarcodes $assign): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:2000'], 'ids.*' => ['integer']]);

        return response()->json(['barcodes' => (object) $assign->handle($data['ids'], $request->user()->id)]);
    }

    /** One line in the audit log per print run (how many labels, which template). */
    public function printed(Request $request): JsonResponse
    {
        $data = $request->validate(['template_id' => ['nullable', 'integer'], 'labels' => ['required', 'integer', 'min:1'], 'products' => ['required', 'integer', 'min:1']]);
        Audit::log('labels.printed', null, $data, $request->user()->id);

        return response()->json(['ok' => true]);
    }

    private function initial(Request $request): array
    {
        $quantities = [];
        foreach (array_filter(explode(',', (string) $request->query('products', ''))) as $part) {
            [$id, $qty] = array_pad(explode(':', $part, 2), 2, 1);
            if (ctype_digit((string) $id)) {
                $quantities[(int) $id] = ($quantities[(int) $id] ?? 0) + max(1, (int) $qty);
            }
        }
        if ($source = $request->query('source')) {
            // Other modules answer with [product_id => quantity] (Purchasing: a received order).
            foreach ((array) $this->hooks->filter('labels.source', [], (string) $source, (int) $request->query('id')) as $id => $qty) {
                $quantities[(int) $id] = ($quantities[(int) $id] ?? 0) + $qty;
            }
        }

        return $quantities ? $this->items->forQuantities(array_slice($quantities, 0, 500, true)) : [];
    }
}

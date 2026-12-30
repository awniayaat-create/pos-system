<?php

namespace Modules\Market\Http\Controllers;

use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Market\Database\Seeders\MarketSeeder;
use Modules\Market\Models\Banner;
use Modules\Market\Models\Store;
use Modules\Market\Services\AppServices;
use Modules\Market\Services\Errands;
use Modules\Market\Services\StoreMenu;

/** What anyone can see before signing in: the home page, the stores, their menus and the search. */
class BrowseController extends Controller
{
    public function __construct(private StoreMenu $menu) {}

    public function home(Request $request, Errands $errands, AppServices $services): JsonResponse
    {
        [$lat, $lng] = $this->place($request);
        $stores = $this->stores($lat, $lng);
        $popular = [];
        foreach ($stores as $row) {
            // One dish of each store in turn, so the first store does not fill the row.
            foreach (array_slice($this->menu->popular($row['store']), 0, 4) as $turn => $item) {
                $popular[$turn][] = $item + ['store_id' => $row['app']['id'], 'store_name' => $row['app']['name'], 'store_open' => $row['app']['open']];
            }
        }
        $apps = array_column($stores, 'app');

        return response()->json([
            'stores' => $apps,
            'banners' => Banner::shown()->get()->map->toApp(),
            'tags' => array_values(array_unique(array_merge([], ...array_column($apps, 'tags')))),
            'popular' => array_slice(array_merge(...$popular), 0, 16),
            'config' => [
                'currency' => Money::currency(), 'decimals' => Money::decimals(), 'support_phone' => Setting::get('market.support_phone') ?: Setting::get('company.phone'),
                'errands' => $errands->enabled(), 'services' => $services->shown(), 'photo_credits' => Setting::get(MarketSeeder::MADE) ? route('market.photos') : null, 'map_tiles' => Setting::get('market.map_tiles', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
                'center' => [(float) Setting::get('market.center_lat', 35.4681), (float) Setting::get('market.center_lng', 44.3922)],
            ],
        ]);
    }

    public function show(Request $request, Store $store): JsonResponse
    {
        abort_unless($store->is_active, 404);
        [$lat, $lng] = $this->place($request);

        return response()->json(['store' => $store->toApp($lat, $lng), 'sections' => $this->menu->sections($store)]);
    }

    /** Stores and dishes by name. */
    public function search(Request $request): JsonResponse
    {
        $q = $this->plain((string) $request->validate(['q' => ['required', 'string', 'max:60']])['q']);
        [$lat, $lng] = $this->place($request);
        $stores = [];
        $items = [];
        foreach ($q === '' ? [] : $this->stores($lat, $lng) as $row) {
            if (str_contains($this->plain($row['app']['name'].' '.implode(' ', $row['app']['tags'])), $q)) {
                $stores[] = $row['app'];
            }
            foreach ($this->menu->sections($row['store']) as $section) {
                foreach ($section['items'] as $item) {
                    if (count($items) < 40 && str_contains($this->plain($item['name'].' '.$item['description']), $q)) {
                        $items[] = $item + ['store_id' => $row['app']['id'], 'store_name' => $row['app']['name'], 'store_open' => $row['app']['open']];
                    }
                }
            }
        }

        return response()->json(['stores' => $stores, 'items' => $items]);
    }

    /** @return list<array{store: Store, app: array}> open and near ones first */
    private function stores(?float $lat, ?float $lng): array
    {
        $rows = Store::where('is_active', true)->orderByDesc('is_featured')->orderBy('sort')->orderBy('id')->get()->map(fn (Store $s) => ['store' => $s, 'app' => $s->toApp($lat, $lng)])->all();
        usort($rows, fn ($a, $b) => [$b['app']['open'] && $b['app']['reaches'], $b['app']['featured'], $a['app']['distance_km'] ?? 0] <=> [$a['app']['open'] && $a['app']['reaches'], $a['app']['featured'], $b['app']['distance_km'] ?? 0]);

        return $rows;
    }

    /** People type ا for أ and ه for ة: compare without the difference. */
    private function plain(string $text): string
    {
        return trim(preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', strtr(mb_strtolower($text), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'گ' => 'ك', 'ک' => 'ك'])));
    }

    /** @return array{0: ?float, 1: ?float} */
    private function place(Request $request): array
    {
        $at = $request->validate(['lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180']]);

        return isset($at['lat'], $at['lng']) ? [(float) $at['lat'], (float) $at['lng']] : [null, null];
    }
}

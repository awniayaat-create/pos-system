<?php

namespace Modules\Restaurant\Http\Controllers;

use App\Core\Sound\SoundDefaults;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Restaurant\Services\RestaurantCatalog;
use Modules\Sessions\Contracts\PosSessions;

/** The waiter app: a phone-sized screen to take orders at the table and send them to the kitchen. */
class WaiterController extends Controller
{
    public function index(Request $request, PosSessions $sessions, ProductCatalog $catalog, RestaurantCatalog $restaurant): Response
    {
        return Inertia::render('Restaurant::Waiter', $this->data($request, $sessions, $catalog, $restaurant));
    }

    /** The same data for the phone app (Sanctum token): GET /api/v1/pos/restaurant/waiter?config= */
    public function api(Request $request, PosSessions $sessions, ProductCatalog $catalog, RestaurantCatalog $restaurant): JsonResponse
    {
        return response()->json($this->data($request, $sessions, $catalog, $restaurant) + [
            'currency' => config('pos.currency'),
            'decimals' => (int) config('pos.currency_decimals', 0),
            'sound' => SoundDefaults::forClients(),
        ]);
    }

    private function data(Request $request, PosSessions $sessions, ProductCatalog $catalog, RestaurantCatalog $restaurant): array
    {
        $registers = collect($sessions->registers())->map(fn ($r) => ['id' => $r['config']->id, 'name' => $r['config']->name])->values();
        // By default the first register that has a floor plan.
        $configId = (int) ($request->query('config') ?: ($registers->first(fn ($r) => $restaurant->floors($r['id']))['id'] ?? $registers->first()['id'] ?? 0));

        return [
            'registers' => $registers,
            'configId' => $configId,
            'catalog' => $catalog->posCatalog(),
            'floors' => $configId ? $restaurant->floors($configId) : [],
            'options' => $restaurant->options(),
            'waiter' => $request->user()->only(['id', 'name']),
        ];
    }
}

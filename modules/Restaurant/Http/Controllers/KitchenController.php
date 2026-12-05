<?php

namespace Modules\Restaurant\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Orders\Events\KitchenOrderReady;
use Modules\Restaurant\Models\KitchenTicket;
use Modules\Restaurant\Services\RestaurantCatalog;

/** The kitchen display: tickets by station, bumped to ready, then served. */
class KitchenController extends Controller
{
    public function index(RestaurantCatalog $catalog): Response
    {
        return Inertia::render('Restaurant::Kitchen', ['stations' => $catalog->stations()]);
    }

    public function tickets(Request $request): JsonResponse
    {
        $station = $request->query('station');

        $tickets = KitchenTicket::with('station', 'ticket:id,uuid')
            ->when($station === 'none', fn ($q) => $q->whereNull('station_id'))
            ->when(is_numeric($station), fn ($q) => $q->where('station_id', (int) $station))
            ->where(fn ($q) => $q->whereIn('state', ['new', 'ready'])->orWhere('served_at', '>=', now()->subMinutes(10)))
            ->orderBy('id')->limit(200)->get();

        return response()->json(['tickets' => $tickets->map->toKds()->all(), 'at' => now()->toIso8601String()]);
    }

    public function state(Request $request, KitchenTicket $kitchenTicket): JsonResponse
    {
        $data = $request->validate(['state' => ['required', 'in:new,ready,served']]);
        $kitchenTicket->update([
            'state' => $data['state'],
            'ready_at' => $data['state'] === 'new' ? null : ($kitchenTicket->ready_at ?? now()),
            'served_at' => $data['state'] === 'served' ? now() : null,
        ]);
        if ($kitchenTicket->reference && $data['state'] !== 'new'
            && ! KitchenTicket::where('reference', $kitchenTicket->reference)->where('state', 'new')->exists()) {
            KitchenOrderReady::dispatch($kitchenTicket->reference); // a delivery order is ready for its driver
        }

        return response()->json(['ticket' => $kitchenTicket->load('station', 'ticket')->toKds()]);
    }

    public function item(KitchenTicket $kitchenTicket, int $index): JsonResponse
    {
        $items = $kitchenTicket->items;
        abort_unless(isset($items[$index]), 404);
        $items[$index]['done'] = ! ($items[$index]['done'] ?? false);
        $kitchenTicket->update(['items' => $items]);

        return response()->json(['ticket' => $kitchenTicket->load('station', 'ticket')->toKds()]);
    }
}

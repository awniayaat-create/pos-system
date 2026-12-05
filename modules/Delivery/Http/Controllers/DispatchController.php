<?php

namespace Modules\Delivery\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Data\ChannelOrderData;
use Modules\Channels\Support\ChannelOrderRejected;
use Modules\Delivery\Models\DeliveryRun;
use Modules\Delivery\Models\Driver;
use Modules\Delivery\Services\Dispatcher;

/** Who takes which order: ready orders on one side, the drivers and what they carry on the other. */
class DispatchController extends Controller
{
    public function __construct(private Dispatcher $dispatcher, private ChannelOrders $orders) {}

    public function index(): Response
    {
        return Inertia::render('Delivery::Dispatch', $this->state());
    }

    public function poll(): JsonResponse
    {
        return response()->json($this->state());
    }

    public function assign(Request $request, string $uuid): JsonResponse
    {
        $driver = Driver::findOrFail($request->validate(['driver_id' => ['required', 'integer']])['driver_id']);
        try {
            $order = $this->dispatcher->assign($uuid, $driver);
        } catch (ChannelOrderRejected $e) {
            return response()->json(['reason' => $e->reason, 'message' => $e->getMessage()], $e->status);
        }

        return response()->json(['order' => $order->toArray() + ['driver_id' => $driver->id]]);
    }

    public function delivered(string $uuid): JsonResponse
    {
        try {
            return response()->json(['order' => $this->dispatcher->delivered($uuid)->toArray()]);
        } catch (ChannelOrderRejected $e) {
            return response()->json(['reason' => $e->reason, 'message' => $e->getMessage()], $e->status);
        }
    }

    private function state(): array
    {
        $open = array_values(array_filter($this->orders->open(), fn (ChannelOrderData $o) => $o->address && in_array($o->state, ['new', 'accepted', 'ready', 'out'], true)));
        $drivers = DeliveryRun::whereIn('channel_order_uuid', array_map(fn ($o) => $o->uuid, $open))->pluck('driver_id', 'channel_order_uuid');

        return [
            'orders' => array_map(fn (ChannelOrderData $o) => $o->toArray() + ['driver_id' => $drivers[$o->uuid] ?? null], $open),
            'drivers' => $this->dispatcher->board(),
        ];
    }
}

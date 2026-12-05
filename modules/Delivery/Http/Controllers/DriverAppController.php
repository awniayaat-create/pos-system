<?php

namespace Modules\Delivery\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Delivery\Models\DeliveryRun;
use Modules\Delivery\Models\Driver;
use Modules\Delivery\Services\Dispatcher;

/** The driver's phone: today's trips, the address and number, and "delivered". */
class DriverAppController extends Controller
{
    public function __construct(private ChannelOrders $orders, private Dispatcher $dispatcher) {}

    public function index(Request $request): Response
    {
        $driver = $this->driver($request);

        return Inertia::render('Delivery::Driver', ['driver' => $driver?->only(['id', 'name']), 'runs' => $this->list($driver)]);
    }

    public function runs(Request $request): JsonResponse
    {
        return response()->json(['runs' => $this->list($this->driver($request))]);
    }

    private function list(?Driver $driver): array
    {
        return $driver ? DeliveryRun::where('driver_id', $driver->id)->where('out_at', '>=', now()->startOfDay())->latest('out_at')->get()->map(function (DeliveryRun $run) {
            $order = $this->orders->find($run->channel_order_uuid);

            return $order ? $order->toArray() + ['to_collect' => $order->paid ? 0 : $run->to_collect, 'out_at' => $run->out_at->toIso8601String(), 'delivered_at' => $run->delivered_at?->toIso8601String()] : null;
        })->filter()->values()->all() : [];
    }

    public function delivered(Request $request, string $uuid): JsonResponse
    {
        $driver = $this->driver($request) ?? abort(403);
        abort_unless(DeliveryRun::where('channel_order_uuid', $uuid)->where('driver_id', $driver->id)->exists(), 404);
        $this->dispatcher->delivered($uuid);

        return response()->json(['runs' => $this->list($driver)]);
    }

    private function driver(Request $request): ?Driver
    {
        return Driver::where('user_id', $request->user()->id)->where('is_active', true)->first();
    }
}

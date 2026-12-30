<?php

namespace Modules\Delivery\Http\Controllers;

use App\Core\Hooks\Hooks;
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

    /** API: everything the driver app's home shows. */
    public function home(Request $request): JsonResponse
    {
        return response()->json($this->state($this->driver($request)));
    }

    /** API: starts or ends the driver's shift in the app. */
    public function online(Request $request): JsonResponse
    {
        $driver = $this->driver($request) ?? abort(403, __('You are not set up as a driver'));
        $driver->update(['is_online' => $request->validate(['online' => ['required', 'boolean']])['online']]);

        return response()->json($this->state($driver));
    }

    /** API: where the driver is, so customers can follow their order. */
    public function location(Request $request): JsonResponse
    {
        $driver = $this->driver($request) ?? abort(403, __('You are not set up as a driver'));
        $at = $request->validate(['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180']]);
        $driver->update(['lat' => $at['lat'], 'lng' => $at['lng'], 'located_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /** API: takes a ready order from the pool. */
    public function take(Request $request, string $uuid): JsonResponse
    {
        $driver = $this->driver($request) ?? abort(403, __('You are not set up as a driver'));
        try {
            $this->dispatcher->claim($uuid, $driver);
        } catch (ChannelOrderRejected $e) {
            return response()->json(['reason' => $e->reason, 'message' => $e->getMessage()] + $this->state($driver), $e->status);
        }

        return response()->json($this->state($driver));
    }

    private function state(?Driver $driver): array
    {
        $runs = $this->list($driver);
        $done = array_filter($runs, fn ($r) => $r['delivered_at'] !== null);

        return [
            'driver' => $driver?->only(['id', 'name', 'phone', 'is_online']),
            'runs' => $runs,
            'pool' => $driver?->is_online ? array_map($this->preview(...), $this->dispatcher->pool()) : [],
            'stats' => [
                'delivered' => count($done),
                'cash' => array_sum(array_column($done, 'to_collect')),
                'fees' => array_sum(array_column($done, 'fee')),
            ],
        ];
    }

    /** Before taking an order a driver sees where it goes and what it pays, not who the people are. */
    private function preview(ChannelOrderData $order): array
    {
        $row = array_diff_key($this->row($order), array_flip(['customer_name', 'customer_phone', 'customer_id']));
        unset($row['pickup']['phone']);

        return $row;
    }

    /** Other modules add what they know about the order: the restaurant to pick it up from, an errand's details. */
    private function row(ChannelOrderData $order, array $extra = []): array
    {
        return app(Hooks::class)->filter('driver.order', $order->toArray() + ['fee' => $order->fee(), 'pickup' => null, 'errand' => null] + $extra, $order);
    }

    private function list(?Driver $driver): array
    {
        return $driver ? DeliveryRun::where('driver_id', $driver->id)->where('out_at', '>=', now()->startOfDay())->latest('out_at')->get()->map(function (DeliveryRun $run) {
            $order = $this->orders->find($run->channel_order_uuid);

            return $order ? $this->row($order, ['to_collect' => $order->paid ? 0 : $run->to_collect, 'out_at' => $run->out_at->toIso8601String(), 'delivered_at' => $run->delivered_at?->toIso8601String()]) : null;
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

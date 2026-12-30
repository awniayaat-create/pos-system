<?php

namespace Modules\Market\Http\Controllers;

use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Support\ChannelOrderRejected;
use Modules\Market\Actions\PlaceErrand;
use Modules\Market\Actions\PlaceOrder;
use Modules\Market\Actions\RateOrder;
use Modules\Market\Http\Middleware\AuthenticateAccount;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Store;
use Modules\Market\Services\Basket;
use Modules\Market\Services\Errands;
use Modules\Market\Services\OrderView;
use Modules\Market\Support\MarketRejected;

/** The customer's cart, orders and errands. */
class OrderController extends Controller
{
    public function __construct(private OrderView $view, private ChannelOrders $orders) {}

    public function quote(Request $request, Store $store, Basket $basket): JsonResponse
    {
        $data = $request->validate($this->cartRules() + ['lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180'], 'due_at' => ['nullable', 'date']]);

        return $this->answer(fn () => ['quote' => $basket->quote($store, $data['lines'], (bool) ($data['pickup'] ?? false),
            isset($data['lat']) ? (float) $data['lat'] : null, isset($data['lng']) ? (float) $data['lng'] : null, $data['code'] ?? null, AuthenticateAccount::account($request), $data['due_at'] ?? null)]);
    }

    public function store(Request $request, Store $store, PlaceOrder $place): JsonResponse
    {
        $data = $request->validate($this->cartRules() + [
            'key' => ['required', 'string', 'min:8', 'max:64'],
            'address_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:300'],
            'due_at' => ['nullable', 'date', 'after:now', 'before:+8 days'],
            'total' => ['required', 'integer', 'min:0'],
        ]);

        return $this->answer(fn () => ['order' => $this->view->one($place(AuthenticateAccount::account($request), $store, $data))], 201);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['orders' => $this->view->many(AuthenticateAccount::account($request)->orders()->latest('id')->limit(50)->get())]);
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        return response()->json(['order' => $this->view->one($this->mine($request, $uuid))]);
    }

    /** Until the restaurant takes it, the customer can change their mind. */
    public function cancel(Request $request, string $uuid): JsonResponse
    {
        $order = $this->mine($request, $uuid);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:200']])['reason'] ?? null;

        return $this->answer(function () use ($order, $reason) {
            if ($this->orders->find($order->uuid)?->state !== 'new') {
                throw new MarketRejected('state', __('The restaurant has started on your order: call them to change it.'), [], 409);
            }
            $this->orders->cancelOrder($order->uuid, $reason ?: __('Cancelled by the customer'));
            AuthenticateAccount::account(request())->notices()->where('once', $order->uuid.':cancelled')->delete(); // they know

            return ['order' => $this->view->one($order)];
        });
    }

    public function rate(Request $request, string $uuid, RateOrder $rate): JsonResponse
    {
        $order = $this->mine($request, $uuid);
        $data = $request->validate(['stars' => ['required', 'integer', 'between:1,5'], 'driver_stars' => ['nullable', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:500']]);

        return $this->answer(fn () => ['order' => $this->view->one($rate($order, $this->orders->find($uuid)?->state ?? '', $data['stars'], $data['driver_stars'] ?? null, $data['comment'] ?? null))]);
    }

    public function errandQuote(Request $request, Errands $errands): JsonResponse
    {
        $data = $request->validate($this->placeRules('pickup', false) + $this->placeRules('dropoff', false));

        return response()->json(['quote' => $errands->quote($data['pickup'] ?? [], $data['dropoff'] ?? [])]);
    }

    public function errand(Request $request, PlaceErrand $place): JsonResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'min:8', 'max:64'], 'type' => ['required', 'in:deliver,buy'], 'what' => ['required', 'string', 'max:200'], 'fee' => ['required', 'integer', 'min:0'],
        ] + $this->placeRules('pickup') + $this->placeRules('dropoff'));

        return $this->answer(fn () => ['order' => $this->view->one($place(AuthenticateAccount::account($request), $data))], 201);
    }

    private function mine(Request $request, string $uuid): MarketOrder
    {
        return AuthenticateAccount::account($request)->orders()->where('uuid', $uuid)->firstOrFail();
    }

    private function answer(Closure $work, int $status = 200): JsonResponse
    {
        try {
            return response()->json($work(), $status);
        } catch (MarketRejected|ChannelOrderRejected $e) {
            return response()->json(['reason' => $e->reason, 'message' => $e->getMessage()] + $e->details, $e->status);
        }
    }

    private function cartRules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:60'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'integer', 'between:1,50'],
            'lines.*.option_ids' => ['nullable', 'array', 'max:30'],
            'lines.*.option_ids.*' => ['integer'],
            'lines.*.note' => ['nullable', 'string', 'max:200'],
            'pickup' => ['boolean'],
            'code' => ['nullable', 'string', 'max:24'],
        ];
    }

    private function placeRules(string $key, bool $full = true): array
    {
        return [
            $key => [$full ? 'required' : 'nullable', 'array'],
            "$key.address" => [$full ? 'required' : 'nullable', 'string', 'max:300'],
            "$key.phone" => ['nullable', 'string', 'max:25', 'regex:/^[0-9+ ]+$/'],
            "$key.lat" => ['nullable', 'numeric', 'between:-90,90'],
            "$key.lng" => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }
}

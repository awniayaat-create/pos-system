<?php

namespace Modules\Delivery\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Data\ChannelOrderData;
use Modules\Channels\Support\ChannelOrderRejected;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Delivery\Models\CustomerAddress;

/** Phone orders: find the caller by number, pick an address, take the order, send it to the kitchen. */
class CallCenterController extends Controller
{
    public function __construct(private ChannelOrders $orders, private CustomerDirectory $customers) {}

    public function index(ProductCatalog $catalog): Response
    {
        $menu = $catalog->posCatalog();
        $sku = (string) Setting::get('channels.delivery_fee_sku', 'DELIVERY');

        return Inertia::render('Delivery::CallCenter', [
            'products' => $menu['products'],
            'categories' => $menu['categories'],
            'deliveryFee' => $catalog->findBySkus([$sku])[$sku]?->price ?? 0,
            'today' => $this->today(),
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $phone = (string) $request->validate(['phone' => ['required', 'string', 'max:40']])['phone'];
        $customer = $this->customers->findByPhone($phone);

        return response()->json([
            'customer' => $customer?->toArray(),
            'addresses' => $customer ? CustomerAddress::where('customer_id', $customer->id)->orderByDesc('last_used_at')->orderByDesc('id')->limit(10)->get()->map->toView() : [],
            'recent' => array_map(fn (ChannelOrderData $o) => $o->toArray(), $this->orders->forPhone($phone)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:40', 'regex:/\d{7,}/'],
            'name' => ['required', 'string', 'max:120'],
            'address_id' => ['nullable', 'integer'],
            'address.label' => ['nullable', 'string', 'max:40'],
            'address.area' => ['nullable', 'string', 'max:80'],
            'address.address' => ['nullable', 'string', 'max:400'],
            'pickup' => ['boolean'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'lines.*.note' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
            'due_at' => ['nullable', 'date', 'after:now'],
            'delivery_fee' => ['boolean'],
        ]);

        $customer = $this->customers->findByPhone($data['phone']) ?? $this->customers->create($data['name'], $data['phone']);
        $address = null;
        if (! ($data['pickup'] ?? false)) {
            $address = ! empty($data['address_id'])
                ? CustomerAddress::where('customer_id', $customer->id)->find($data['address_id'])
                : (! empty($data['address']['address']) ? CustomerAddress::create(['customer_id' => $customer->id] + array_intersect_key($data['address'], array_flip(['label', 'area', 'address']))) : null);
            if (! $address) {
                return response()->json(['message' => __('Pick or type the delivery address.'), 'errors' => ['address' => [__('Pick or type the delivery address.')]]], 422);
            }
            $address->update(['last_used_at' => now()]);
        }

        try {
            $order = $this->orders->place('phone', [
                'customer_id' => $customer->id,
                'customer_name' => $data['name'],
                'customer_phone' => $data['phone'],
                'address' => $address?->full(),
                'lat' => $address?->lat,
                'lng' => $address?->lng,
                'lines' => $data['lines'],
                'note' => $data['note'] ?? null,
                'due_at' => $data['due_at'] ?? null,
                'delivery_fee' => $address && ($data['delivery_fee'] ?? true),
                'prepaid' => false,
            ], $request->user()->id);
        } catch (ChannelOrderRejected $e) {
            return response()->json(['reason' => $e->reason, 'message' => $e->getMessage()] + $e->details, $e->status);
        }

        return response()->json(['order' => $order->toArray(), 'today' => $this->today()], 201);
    }

    public function todayJson(): JsonResponse
    {
        return response()->json(['today' => $this->today()]);
    }

    private function today(): array
    {
        return array_map(fn (ChannelOrderData $o) => $o->toArray(), $this->orders->today('phone'));
    }
}

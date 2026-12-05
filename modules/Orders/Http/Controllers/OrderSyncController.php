<?php

namespace Modules\Orders\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Orders\Actions\RecordOrder;
use Modules\Orders\Http\Requests\SyncOrdersRequest;
use Modules\Orders\Models\Order;
use Modules\Orders\Services\OrderPresenter;
use Modules\Orders\Support\OrderRejected;

class OrderSyncController extends Controller
{
    /**
     * Records a batch of orders. Each order succeeds or fails on its own;
     * the response says, for every client_uuid, accepted / duplicate / rejected.
     */
    public function sync(SyncOrdersRequest $request, RecordOrder $record): JsonResponse
    {
        $results = [];
        foreach ($request->validated('orders') as $input) {
            try {
                ['order' => $order, 'duplicate' => $duplicate] = $record($input, $request->user());
                $results[] = [
                    'client_uuid' => $input['client_uuid'],
                    'status' => $duplicate ? 'duplicate' : 'accepted',
                    'id' => $order->id,
                    'number' => $order->number,
                    'flags' => $order->flags ?? [],
                ];
            } catch (OrderRejected $e) {
                $results[] = ['client_uuid' => $input['client_uuid'], 'status' => 'rejected', 'reason' => $e->reason, 'message' => $e->getMessage()];
            }
        }

        return response()->json(['results' => $results]);
    }

    /** Recent orders of a register, by number or the receipt's QR code, for refunds and reprints. */
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $orders = Order::query()
            ->where('pos_config_id', $request->integer('config'))
            ->when($q !== '', fn ($query) => $query->where('number', 'like', '%'.Str::of($q)->replace(['%', '_'], '')->toString().'%'))
            ->latest('ordered_at')
            ->limit(30)
            ->get(['id', 'number', 'total', 'is_refund', 'ordered_at', 'user_id'])
            ->map(fn (Order $o) => $o->only(['id', 'number', 'total', 'is_refund']) + ['ordered_at' => $o->ordered_at->toIso8601String()]);

        return response()->json(['orders' => $orders]);
    }

    public function show(Order $order, OrderPresenter $presenter): JsonResponse
    {
        return response()->json(['order' => $presenter->present($order)]);
    }
}

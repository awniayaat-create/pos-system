<?php

namespace Modules\Channels\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Channels\Models\Channel;
use Modules\Channels\Models\ChannelOrder;
use Modules\Channels\Services\ChannelOrderBook;
use Modules\Channels\Support\ChannelOrderRejected;

/** The cashier screen's delivery board: accept, ready, hand over, cancel. Paying goes through the usual order sync. */
class PosChannelController extends Controller
{
    public function __construct(private ChannelOrderBook $book) {}

    public function index(): JsonResponse
    {
        $orders = ChannelOrder::open()->with('channel')->orderBy('id')->limit(300)->get();

        return response()->json([
            'orders' => $orders->map->toPos()->values(),
            'channels' => Channel::where('is_active', true)->orderBy('id')->get()->map->toPos()->values(),
            'at' => now()->toIso8601String(),
        ]);
    }

    public function pause(Request $request, Channel $channel): JsonResponse
    {
        $data = $request->validate(['minutes' => ['required', 'integer', 'in:0,15,30,60,120']]);
        $this->book->pause($channel, (int) $data['minutes'], $request->user()->id);

        return response()->json(['channel' => $channel->refresh()->toPos()]);
    }

    public function move(Request $request, ChannelOrder $channelOrder, string $action): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255'], 'courier' => ['nullable', 'string', 'max:80']]);
        $kitchen = [];
        try {
            match ($action) {
                'accept' => $kitchen = $this->book->accept($channelOrder, $request->user()->name),
                'ready' => $this->book->move($channelOrder, 'ready', ['ready_at' => now()]),
                'out' => $this->book->dispatch($channelOrder->uuid, $data['courier'] ?? $channelOrder->channel->name),
                'delivered' => $this->book->delivered($channelOrder->uuid),
                'cancel' => $this->book->cancel($channelOrder, $data['reason'] ?? '', $request->user()->id),
                default => abort(404),
            };
        } catch (ChannelOrderRejected $e) {
            return response()->json(['reason' => $e->reason, 'message' => $e->getMessage(), 'order' => $channelOrder->refresh()->toPos()], $e->status);
        }

        return response()->json(['order' => $channelOrder->refresh()->toPos(), 'kitchen' => $kitchen]);
    }
}

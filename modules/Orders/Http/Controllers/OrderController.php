<?php

namespace Modules\Orders\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Orders\Models\Order;
use Modules\Orders\Services\OrderPresenter;
use Modules\Sessions\Contracts\PosSessions;

/** Back office: browse and inspect orders. */
class OrderController extends Controller
{
    public function index(Request $request, PosSessions $sessions): Response
    {
        $filters = $request->only(['q', 'config', 'type', 'flagged', 'from', 'to']);
        $orders = Order::query()
            ->with('user:id,name')
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where('number', 'like', "%{$term}%"))
            ->when($filters['config'] ?? null, fn ($q, $c) => $q->where('pos_config_id', $c))
            ->when(($filters['type'] ?? null) === 'refund', fn ($q) => $q->where('is_refund', true))
            ->when(($filters['type'] ?? null) === 'sale', fn ($q) => $q->where('is_refund', false))
            ->when($filters['flagged'] ?? null, fn ($q) => $q->whereNotNull('flags'))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('ordered_at', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('ordered_at', '<=', $d))
            ->latest('ordered_at')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (Order $o) => [
                'id' => $o->id, 'number' => $o->number, 'cashier' => $o->user?->name, 'total' => $o->total,
                'is_refund' => $o->is_refund, 'flagged' => ! empty($o->flags), 'ordered_at' => $o->ordered_at->toIso8601String(),
            ]);

        return Inertia::render('Orders::Orders/Index', [
            'orders' => $orders,
            'configs' => array_map(fn ($r) => ['id' => $r['config']->id, 'name' => $r['config']->name], $sessions->registers(false)),
            'filters' => $filters,
        ]);
    }

    public function show(Order $order, OrderPresenter $presenter): Response
    {
        return Inertia::render('Orders::Orders/Show', ['order' => $presenter->present($order)]);
    }
}

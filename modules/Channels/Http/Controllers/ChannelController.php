<?php

namespace Modules\Channels\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Channels\Models\Channel;
use Modules\Channels\Models\ChannelOrder;
use Modules\Payments\Contracts\PaymentMethods;

/** The channels (delivery apps, phone, website), their keys, and how each sold. */
class ChannelController extends Controller
{
    public function index(Request $request, PaymentMethods $methods): Response
    {
        $days = in_array((int) $request->query('days'), [1, 7, 30], true) ? (int) $request->query('days') : 7;
        $since = now()->subDays($days - 1)->startOfDay();
        $stats = ChannelOrder::where('created_at', '>=', $since)
            ->groupBy('channel_id')
            ->select('channel_id', DB::raw('COUNT(*) as orders'),
                DB::raw("SUM(CASE WHEN state = 'cancelled' THEN 1 ELSE 0 END) as cancelled"),
                DB::raw("SUM(CASE WHEN state <> 'cancelled' THEN total ELSE 0 END) as sales"))
            ->get()->keyBy('channel_id');

        $channels = Channel::orderBy('id')->get()->map(function (Channel $c) use ($stats) {
            $s = $stats[$c->id] ?? null;
            $sales = (int) ($s->sales ?? 0);

            return [
                'id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'kind' => $c->kind, 'color' => $c->color,
                'commission_percent' => $c->commission_percent, 'payment_method_id' => $c->payment_method_id,
                'webhook_url' => $c->webhook_url, 'auto_accept' => $c->auto_accept, 'is_active' => $c->is_active,
                'max_orders' => $c->max_orders, 'paused' => $c->isPaused(),
                'has_key' => (bool) $c->token,
                'orders' => (int) ($s->orders ?? 0), 'cancelled' => (int) ($s->cancelled ?? 0), 'sales' => $sales,
                'commission' => (int) round($sales * $c->commission_percent / 100),
            ];
        });

        $recent = ChannelOrder::with('channel')->latest('id')
            ->when($request->query('channel'), fn ($q, $id) => $q->where('channel_id', (int) $id))
            ->limit(50)->get()->map->toPos();

        return Inertia::render('Channels::Index', [
            'channels' => $channels,
            'recent' => $recent,
            'days' => $days,
            'filter' => $request->query('channel'),
            'paymentMethods' => array_values(array_map(fn ($m) => ['id' => $m->id, 'name' => $m->name], $methods->active())),
            'apiBase' => url('/api/v1/channels'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $channel = Channel::create($data);
        Audit::log('channel.created', $channel, ['code' => $channel->code]);

        return back()->with('success', __('Channel saved.'));
    }

    public function update(Request $request, Channel $channel): RedirectResponse
    {
        $channel->update($this->validated($request, $channel));
        Audit::log('channel.updated', $channel, ['code' => $channel->code]);

        return back()->with('success', __('Channel saved.'));
    }

    /** A new key for the app: shown once. The old key stops working. */
    public function key(Channel $channel): JsonResponse
    {
        $token = Str::random(40);
        $channel->update(['token' => $token]);
        Audit::log('channel.key_issued', $channel, ['code' => $channel->code]);

        return response()->json(['token' => $token]);
    }

    private function validated(Request $request, ?Channel $channel): array
    {
        $data = $request->validate([
            'code' => [$channel ? 'prohibited' : 'required', 'string', 'max:32', 'regex:/^[a-z0-9_-]+$/', Rule::unique('channels', 'code')],
            'name' => ['required', 'string', 'max:80'],
            'kind' => ['required', 'in:app,phone,web'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'commission_percent' => ['nullable', 'numeric', 'between:0,100'],
            'payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id'],
            'webhook_url' => ['nullable', 'url:https,http', 'max:255'],
            'auto_accept' => ['boolean'],
            'max_orders' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'is_active' => ['boolean'],
        ]);
        $data['commission_percent'] ??= 0;

        return $data;
    }
}

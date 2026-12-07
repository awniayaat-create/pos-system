<?php

namespace Modules\CustomerDisplay\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Sessions\Contracts\PosSessions;

/** The customer's view of the order being rung up. */
class DisplayController extends Controller
{
    public function show(int $posConfig, PosSessions $sessions): Response
    {
        return $this->page($posConfig, $sessions, null);
    }

    public function public(int $posConfig, PosSessions $sessions): Response
    {
        return $this->page($posConfig, $sessions, URL::signedRoute('display.state', ['posConfig' => $posConfig]));
    }

    /** The cashier screen sends what the customer should see (lines, totals, paid). */
    public function push(Request $request, int $posConfig): JsonResponse
    {
        $data = $request->validate([
            'state' => ['required', 'array'],
            'state.status' => ['required', 'in:idle,order,paid'],
            'state.lines' => ['array', 'max:300'],
            'state.lines.*.name' => ['required', 'string', 'max:200'],
            'state.lines.*.quantity' => ['required', 'string', 'max:20'],
            'state.lines.*.total' => ['required', 'integer'],
            'state.lines.*.note' => ['nullable', 'string', 'max:200'],
            'state.total' => ['nullable', 'integer'],
            'state.discount' => ['nullable', 'integer'],
            'state.service' => ['nullable', 'integer'],
            'state.tax' => ['nullable', 'integer'],
            'state.tip' => ['nullable', 'integer'],
            'state.change' => ['nullable', 'integer'],
            'state.order_type' => ['nullable', 'string', 'max:60'],
            'state.customer' => ['nullable', 'string', 'max:120'],
            'state.extra' => ['nullable', 'string', 'max:120'],
        ]);
        $state = $data['state'] + ['at' => now()->getTimestampMs()];
        Cache::put($this->key($posConfig), $state, now()->addHours(12));

        return response()->json(['ok' => true]);
    }

    public function state(int $posConfig): JsonResponse
    {
        return response()->json(['state' => Cache::get($this->key($posConfig), ['status' => 'idle'])]);
    }

    private function page(int $posConfig, PosSessions $sessions, ?string $pollUrl): Response
    {
        $register = collect($sessions->registers())->first(fn ($r) => $r['config']->id === $posConfig);
        abort_unless($register, 404);

        return Inertia::render('CustomerDisplay::Screen', [
            'register' => ['id' => $posConfig, 'name' => $register['config']->name],
            'company' => ['name' => Setting::get('company.name') ?: config('app.name'), 'phone' => Setting::get('company.phone')],
            'welcome' => (string) Setting::get('display.welcome', ''),
            'pollUrl' => $pollUrl,
        ]);
    }

    private function key(int $posConfig): string
    {
        return "customer_display.{$posConfig}";
    }
}

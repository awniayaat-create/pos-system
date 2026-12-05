<?php

namespace Modules\Sessions\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Payments\Contracts\PaymentMethods;
use Modules\Sessions\Actions\SavePosConfig;
use Modules\Sessions\Models\PosConfig;

class PosConfigController extends Controller
{
    public function index(PaymentMethods $methods): Response
    {
        return Inertia::render('Sessions::Configs/Index', [
            'configs' => PosConfig::with('openSession.opener:id,name')->orderBy('code')->get()->map(fn (PosConfig $c) => [
                ...$c->only(['id', 'name', 'code', 'is_active', 'receipt_header', 'receipt_footer']),
                'payment_method_ids' => $c->paymentMethodIds(),
                'open_session' => $c->openSession ? ['id' => $c->openSession->id, 'name' => $c->openSession->name(), 'opened_by' => $c->openSession->opener?->name] : null,
            ]),
            'paymentMethods' => array_values(array_map(fn ($m) => $m->toArray(), $methods->active())),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->save(new PosConfig, $request);

        return back()->with('success', __('Register saved.'));
    }

    public function update(Request $request, PosConfig $posConfig): RedirectResponse
    {
        $this->save($posConfig, $request);

        return back()->with('success', __('Register saved.'));
    }

    private function save(PosConfig $config, Request $request): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'alpha_num:ascii', 'max:8', Rule::unique('pos_configs')->ignore($config)],
            'is_active' => ['boolean'],
            'receipt_header' => ['nullable', 'string', 'max:500'],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
            'payment_method_ids' => ['array'],
            'payment_method_ids.*' => ['integer', 'exists:payment_methods,id'],
        ]);

        app(SavePosConfig::class)($config, $data);
    }
}

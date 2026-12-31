<?php

namespace App\Http\Controllers;

use App\Core\Audit\Audit;
use App\Core\Subscription\Subscription;
use App\Models\Setting;
use App\Support\OfflineLicensing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The shop's subscription: how long it runs, and where to type a renewal code. */
class SubscriptionController extends Controller
{
    public function show(Request $request, Subscription $subscription): Response
    {
        abort_unless(config('subscription.enabled'), 404);
        $status = $subscription->status();
        $installation = OfflineLicensing::machineId();
        $phone = preg_replace('/\D+/', '', (string) config('subscription.vendor_phone'));
        $text = __('Hello, I want to renew the Nuqta POS subscription for :shop (installation :id).', [
            'shop' => $status['shop'] ?? Setting::get('company.name'), 'id' => $installation,
        ]);

        return Inertia::render('Subscription', [
            'status' => $status,
            'installation' => $installation,
            'canManage' => $request->user()->hasPermission('subscription.manage'),
            'contact' => [
                'whatsapp' => $phone ? 'https://wa.me/'.$phone.'?text='.rawurlencode($text) : null,
                'url' => config('subscription.vendor_url'),
            ],
            'plans' => config('subscription.plans'),
            'free' => config('subscription.free.enabled') ? ['registers' => config('subscription.free.registers')] : null,
        ]);
    }

    public function store(Request $request, Subscription $subscription): RedirectResponse
    {
        abort_unless(config('subscription.enabled') && $request->user()->hasPermission('subscription.manage'), 403);
        $data = $request->validate(['code' => ['required', 'string', 'max:2000']]);
        $payload = $subscription->apply($data['code']);
        if (! $payload) {
            return back()->withErrors(['code' => __('This code is not valid. Copy it again exactly as you got it.')]);
        }
        Audit::log('subscription.renewed', null, ['id' => $payload['id'] ?? null, 'plan' => $payload['plan'] ?? null, 'until' => $payload['until']]);

        return redirect()->route('subscription')->with('success', __('Subscription renewed until :date.', ['date' => $payload['until']]));
    }
}

<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\ShopSignup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The vendor's public page where a shop asks for Nuqta POS (only on the vendor's server). */
class SignupController extends Controller
{
    public function show(Request $request): Response
    {
        abort_unless(config('subscription.vendor'), 404);

        return Inertia::render('Vendor/Signup', [
            'plans' => collect($this->plans())->map(fn ($p, $key) => ['key' => $key, 'registers' => $p['registers'], 'price' => $p['price']])->values(),
            'trialDays' => (int) config('subscription.trial_days'),
            'contact' => ['phone' => config('subscription.vendor_phone'), 'url' => config('subscription.vendor_url')],
            'done' => (bool) $request->session()->get('signed_up'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(config('subscription.vendor'), 404);
        // A hidden field people do not see; bots fill it.
        if ($request->filled('website')) {
            return redirect()->route('signup')->with('signed_up', true);
        }
        $data = $request->validate([
            'shop' => ['required', 'string', 'max:120'],
            'owner' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32', 'regex:/^[+0-9 ()-]{7,}$/'],
            'city' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:190'],
            'business' => ['required', Rule::in(ShopSignup::BUSINESSES)],
            'plan' => ['required', Rule::in(array_keys($this->plans()))],
            'branches' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        ShopSignup::create($data + ['branches' => $data['branches'] ?? 1, 'ip' => $request->ip()]);

        return redirect()->route('signup')->with('signed_up', true);
    }

    /** The free plan first, while there is one. */
    private function plans(): array
    {
        $free = config('subscription.free');

        return ($free['enabled'] ? ['free' => ['registers' => $free['registers'], 'price' => 0]] : []) + config('subscription.plans');
    }
}

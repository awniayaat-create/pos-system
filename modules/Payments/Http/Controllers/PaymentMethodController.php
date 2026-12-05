<?php

namespace Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Payments\Data\PaymentMethodData;
use Modules\Payments\Enums\PaymentType;
use Modules\Payments\Models\PaymentMethod;

class PaymentMethodController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Payments::Index', [
            'methods' => PaymentMethod::orderBy('sort')->orderBy('id')->get(),
            'types' => array_column(PaymentType::cases(), 'value'),
            'currencies' => array_keys(config('pos.foreign_currencies')),
            'wallets' => PaymentMethodData::WALLETS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        PaymentMethod::create($this->validated($request));

        return back()->with('success', __('Payment method saved.'));
    }

    public function update(Request $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        $paymentMethod->update($this->validated($request));

        return back()->with('success', __('Payment method saved.'));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::enum(PaymentType::class)],
            'is_active' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'journal_code' => ['nullable', 'string', 'max:32'],
            'currency' => ['nullable', 'required_if:type,foreign_cash', Rule::in(array_keys(config('pos.foreign_currencies')))],
            'wallet' => ['nullable', 'required_if:type,transfer', Rule::in(PaymentMethodData::WALLETS)],
            'merchant_qr' => ['nullable', 'string', 'max:500'],
            'require_reference' => ['boolean'],
        ]) + ['currency' => null, 'wallet' => null, 'merchant_qr' => null];
    }
}

<?php

namespace Modules\Customers\Http\Controllers;

use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Customers\Actions\ReceivePayment;
use Modules\Customers\Models\Customer;

/** Customers from the cashier screen (JSON). */
class PosCustomerController extends Controller
{
    /** Every active customer, small enough to keep on the device for offline search. */
    public function index(): JsonResponse
    {
        return response()->json([
            'customers' => Customer::where('is_active', true)->orderBy('name')->limit(5000)->get()->map(fn (Customer $c) => $c->toData()->toArray()),
        ]);
    }

    public function show(Customer $customer): JsonResponse
    {
        return response()->json(['customer' => $customer->toData()->toArray() + ['credit_available' => $customer->creditAvailable()]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);
        $customer = Customer::create($data);

        return response()->json(['customer' => $customer->toData()->toArray()], 201);
    }

    public function payment(Request $request, Customer $customer, ReceivePayment $receive): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d+(\.\d+)?$/'],
            'method_id' => ['required', 'integer'],
            'session_id' => ['required', 'integer'],
            'client_uuid' => ['required', 'uuid'],
        ]);
        $entry = $receive($customer, $request->user(), Money::fromMajor($data['amount']), (int) $data['method_id'], (int) $data['session_id'], $data['client_uuid']);

        return response()->json(['entry' => $entry, 'customer' => $customer->fresh()->toData()->toArray()], 201);
    }
}

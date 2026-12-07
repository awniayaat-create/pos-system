<?php

namespace Modules\Orders\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A batch of orders from the cashier screen (online now, the offline outbox later). */
class SyncOrdersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('pos.sell');
    }

    public function rules(): array
    {
        $qty = 'regex:/^-?\d{1,9}(\.\d{1,3})?$/';
        $pct = 'regex:/^\d{1,3}(\.\d{1,3})?$/';

        return [
            'orders' => ['required', 'array', 'min:1', 'max:'.config('pos.sync.batch_size', 50)],
            'orders.*.client_uuid' => ['required', 'uuid'],
            'orders.*.session_id' => ['required', 'integer'],
            'orders.*.local_number' => ['nullable', 'string', 'max:32'],
            'orders.*.ordered_at' => ['nullable', 'date'],
            'orders.*.cashier_token' => ['nullable', 'string'],
            'orders.*.customer_id' => ['nullable', 'integer'],
            'orders.*.refunded_order_id' => ['nullable', 'integer'],
            'orders.*.order_discount_percent' => ['nullable', $pct],
            'orders.*.note' => ['nullable', 'string', 'max:500'],
            'orders.*.channel' => ['nullable', 'string', 'max:32', 'regex:/^[a-z0-9_-]+$/'],
            'orders.*.total' => ['nullable', 'integer'],
            'orders.*.tip' => ['nullable', 'integer', 'min:0'],
            'orders.*.pricelist_id' => ['nullable', 'integer'],
            'orders.*.order_type_id' => ['nullable', 'integer'],
            'orders.*.approvals' => ['nullable', 'array'],
            'orders.*.approvals.*' => ['nullable', 'string'],
            'orders.*.lines' => ['required', 'array', 'min:1', 'max:500'],
            'orders.*.lines.*.product_id' => ['required', 'integer'],
            'orders.*.lines.*.quantity' => ['required', $qty],
            'orders.*.lines.*.unit_price' => ['required', 'integer', 'min:0'],
            'orders.*.lines.*.discount_percent' => ['nullable', $pct],
            'orders.*.lines.*.discount_amount' => ['nullable', 'integer', 'min:0'],
            'orders.*.lines.*.promotion_id' => ['nullable', 'integer'],
            'orders.*.lines.*.option_ids' => ['nullable', 'array', 'max:30'],
            'orders.*.lines.*.option_ids.*' => ['integer'],
            'orders.*.lines.*.note' => ['nullable', 'string', 'max:255'],
            'orders.*.lines.*.refunded_line_id' => ['nullable', 'integer'],
            'orders.*.lines.*.serials' => ['nullable', 'array', 'max:100'],
            'orders.*.lines.*.serials.*' => ['string', 'max:64'],
            'orders.*.lines.*.combo' => ['nullable', 'array'],
            'orders.*.lines.*.combo.key' => ['required_with:orders.*.lines.*.combo', 'string', 'max:64'],
            'orders.*.lines.*.combo.product_id' => ['required_with:orders.*.lines.*.combo', 'integer'],
            'orders.*.lines.*.combo.item_id' => ['required_with:orders.*.lines.*.combo', 'integer'],
            'orders.*.payments' => ['required', 'array', 'min:1', 'max:10'],
            'orders.*.payments.*.method_id' => ['required', 'integer'],
            'orders.*.payments.*.amount' => ['required', 'integer'],
            'orders.*.payments.*.reference' => ['nullable', 'string', 'max:120'],
            'orders.*.payments.*.foreign_amount' => ['nullable', 'integer'],
            'orders.*.payments.*.rate' => ['nullable', 'numeric', 'gt:0', 'max:1000000000'],
        ];
    }
}

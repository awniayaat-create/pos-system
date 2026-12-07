<?php

namespace Modules\Orders\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Orders\Data\OrderData;

/** A paid order. Never edited after it is recorded; corrections are refunds. */
class Order extends Model
{
    protected $table = 'pos_orders';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_refund' => 'boolean',
            'subtotal' => 'integer', 'tax_total' => 'integer', 'discount_total' => 'integer', 'rounding' => 'integer',
            'total' => 'integer', 'paid_total' => 'integer', 'change' => 'integer', 'service_charge' => 'integer', 'tip' => 'integer',
            'flags' => 'array', 'approvals' => 'array',
            'ordered_at' => 'datetime', 'synced_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class, 'pos_order_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'pos_order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function refundedOrder(): BelongsTo
    {
        return $this->belongsTo(self::class, 'refunded_order_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(self::class, 'refunded_order_id');
    }

    public function toData(): OrderData
    {
        $this->loadMissing('lines', 'payments');

        return new OrderData(
            id: $this->id,
            number: $this->number,
            sessionId: $this->pos_session_id,
            configId: $this->pos_config_id,
            userId: $this->user_id,
            customerId: $this->customer_id,
            isRefund: $this->is_refund,
            total: $this->total,
            lines: $this->lines->map(fn (OrderLine $l) => [
                'id' => $l->id, 'product_id' => $l->product_id, 'quantity' => (string) $l->quantity,
                'unit_cost' => $l->unit_cost, 'total' => $l->total, 'subtotal' => $l->subtotal,
                'name' => $l->name, 'options' => $l->options ?? [], 'combo' => $l->combo, 'serials' => $l->serials ?? [], 'gross' => $l->gross, 'discount' => $l->discount, 'tax' => $l->tax, 'taxes' => $l->taxes ?? [],
            ])->all(),
            payments: $this->payments->map(fn (Payment $p) => ['method_id' => $p->payment_method_id, 'amount' => $p->amount])->all(),
            orderedAt: $this->ordered_at->toImmutable(),
            clientUuid: $this->client_uuid,
            channel: $this->channel,
            serviceCharge: $this->service_charge,
            tip: $this->tip,
            orderType: $this->order_type,
        );
    }
}

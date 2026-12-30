<?php

namespace Modules\Channels\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Channels\Data\ChannelOrderData;

class ChannelOrder extends Model
{
    public const STATES = ['new', 'accepted', 'ready', 'out', 'delivered', 'cancelled'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'lines' => 'array', 'prepaid' => 'boolean', 'total' => 'integer', 'lat' => 'float', 'lng' => 'float',
            'due_at' => 'datetime', 'accepted_at' => 'datetime', 'ready_at' => 'datetime', 'out_at' => 'datetime',
            'delivered_at' => 'datetime', 'paid_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    /** Still needs someone: not cancelled, and not both delivered and paid. */
    public function scopeOpen(Builder $query): void
    {
        $query->where('state', '!=', 'cancelled')
            ->where(fn ($q) => $q->where('state', '!=', 'delivered')->orWhereNull('paid_at'));
    }

    public function toData(): ChannelOrderData
    {
        $this->loadMissing('channel');

        return new ChannelOrderData(
            uuid: $this->uuid,
            number: $this->number,
            channel: $this->channel->code,
            channelName: $this->channel->name,
            state: $this->state,
            customerId: $this->customer_id,
            customerName: $this->customer_name,
            customerPhone: $this->customer_phone,
            address: $this->address,
            lat: $this->lat,
            lng: $this->lng,
            lines: $this->lines,
            total: $this->total,
            prepaid: $this->prepaid,
            paid: $this->paid_at !== null,
            courier: $this->courier,
            note: $this->note,
            externalId: $this->external_id,
            placedAt: $this->created_at->toImmutable(),
            dueAt: $this->due_at?->toImmutable(),
            channelKind: $this->channel->kind,
            cancelReason: $this->cancel_reason,
            times: [
                'accepted' => $this->accepted_at?->toIso8601String(), 'ready' => $this->ready_at?->toIso8601String(), 'out' => $this->out_at?->toIso8601String(),
                'delivered' => $this->delivered_at?->toIso8601String(), 'cancelled' => $this->cancelled_at?->toIso8601String(),
            ],
        );
    }

    public function toPos(): array
    {
        return $this->toData()->toArray() + [
            'channel_color' => $this->channel->color,
            'channel_kind' => $this->channel->kind,
            'payment_method_id' => $this->channel->payment_method_id,
            'cancel_reason' => $this->cancel_reason,
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            'ready_at' => $this->ready_at?->toIso8601String(),
            'out_at' => $this->out_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
        ];
    }
}

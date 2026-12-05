<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KitchenTicket extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['items' => 'array', 'ready_at' => 'datetime', 'served_at' => 'datetime'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'restaurant_ticket_id');
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    public function toKds(): array
    {
        return [
            'id' => $this->id, 'number' => $this->number, 'station_id' => $this->station_id, 'station' => $this->station?->name,
            'printer' => $this->station?->printer, 'table' => $this->table_name, 'waiter' => $this->waiter_name,
            'items' => $this->items, 'state' => $this->state, 'created_at' => $this->created_at?->toIso8601String(),
            'ready_at' => $this->ready_at?->toIso8601String(), 'ticket_uuid' => $this->ticket?->uuid ?? $this->reference,
        ];
    }
}

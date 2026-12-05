<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An open bill on a table (or a takeaway), shared by every device of the shop.
 * Its uuid becomes the order's client_uuid when it is paid.
 */
class Ticket extends Model
{
    protected $table = 'restaurant_tickets';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'total' => 'integer', 'guests' => 'integer', 'version' => 'integer', 'opened_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(Table::class, 'table_id');
    }

    public function kitchenTickets(): HasMany
    {
        return $this->hasMany(KitchenTicket::class, 'restaurant_ticket_id');
    }

    public function displayName(): string
    {
        return trim(($this->diningTable?->name ?? __('Takeaway')).($this->label ? ' · '.$this->label : ''));
    }

    public function toPos(): array
    {
        return [
            'uuid' => $this->uuid, 'config_id' => $this->pos_config_id, 'table_id' => $this->table_id, 'label' => $this->label,
            'name' => $this->displayName(), 'guests' => $this->guests, 'waiter_id' => $this->waiter_id, 'state' => $this->state,
            'lines' => $this->lines ?? [], 'total' => $this->total, 'version' => $this->version,
            'opened_at' => $this->opened_at?->toIso8601String(),
        ];
    }
}

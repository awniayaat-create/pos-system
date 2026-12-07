<?php

namespace Modules\Serials\Models;

use Illuminate\Database\Eloquent\Model;

class SerialNumber extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['sold_at' => 'datetime', 'warranty_until' => 'date'];

    /** Under warranty today (in the shop's time)? */
    public function underWarranty(): bool
    {
        return $this->status === 'sold' && $this->warranty_until !== null
            && $this->warranty_until->toDateString() >= now(config('pos.timezone', 'UTC'))->toDateString();
    }

    public function toRow(array $productNames = [], array $customerNames = []): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'product' => $productNames[$this->product_id] ?? '#'.$this->product_id,
            'serial' => $this->serial,
            'status' => $this->status,
            'order_id' => $this->order_id,
            'order_number' => $this->order_number,
            'customer' => $this->customer_id ? ($customerNames[$this->customer_id] ?? '#'.$this->customer_id) : null,
            'sold_at' => $this->sold_at?->setTimezone(config('pos.timezone', 'UTC'))->format('Y-m-d H:i'),
            'warranty_until' => $this->warranty_until?->toDateString(),
            'under_warranty' => $this->underWarranty(),
            'note' => $this->note,
        ];
    }
}

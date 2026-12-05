<?php

namespace Modules\Promotions\Models;

use Illuminate\Database\Eloquent\Model;

class Promotion extends Model
{
    protected $fillable = ['name', 'type', 'applies_to', 'product_ids', 'category_ids', 'percent', 'min_qty', 'buy_qty', 'free_qty', 'starts_on', 'ends_on', 'weekdays', 'time_from', 'time_to', 'is_active'];

    protected $attributes = ['is_active' => true, 'applies_to' => 'all'];

    protected function casts(): array
    {
        return [
            'product_ids' => 'array', 'category_ids' => 'array', 'weekdays' => 'array',
            'buy_qty' => 'integer', 'free_qty' => 'integer', 'is_active' => 'boolean',
            'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d',
        ];
    }

    /** "20.00" → "20", "2.50" → "2.5", 20 → "20". */
    private static function decimal(mixed $value): string
    {
        $text = (string) ($value ?? '0');

        return str_contains($text, '.') ? (rtrim(rtrim($text, '0'), '.') ?: '0') : ($text === '' ? '0' : $text);
    }

    /** The shape both pricing engines (PHP and JS) read. */
    public function toEngine(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'applies_to' => $this->applies_to,
            'product_ids' => array_map('intval', $this->product_ids ?? []),
            'category_ids' => array_map('intval', $this->category_ids ?? []),
            'percent' => self::decimal($this->percent),
            'min_qty' => self::decimal($this->min_qty),
            'buy_qty' => (int) $this->buy_qty,
            'free_qty' => (int) $this->free_qty,
            'starts_on' => $this->starts_on?->format('Y-m-d'),
            'ends_on' => $this->ends_on?->format('Y-m-d'),
            'weekdays' => $this->weekdays ? array_map('intval', $this->weekdays) : null,
            'time_from' => $this->time_from,
            'time_to' => $this->time_to,
            'is_active' => $this->is_active,
        ];
    }
}

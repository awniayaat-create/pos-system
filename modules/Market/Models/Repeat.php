<?php

namespace Modules\Market\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An order that comes again every week on the days the customer picked. */
class Repeat extends Model
{
    /** It is sent to the store this long before the time asked for. */
    public const LEAD_MINUTES = 60;

    protected $table = 'market_repeats';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'days' => 'array', 'pickup' => 'boolean', 'is_active' => 'boolean', 'total' => 'integer', 'next_at' => 'immutable_datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    /** The first of its days, in the shop's local time, that is still far enough ahead. */
    public function following(?CarbonImmutable $after = null): ?CarbonImmutable
    {
        $after = ($after ?? CarbonImmutable::now()->addMinutes(self::LEAD_MINUTES))->setTimezone((string) config('pos.timezone'));
        for ($i = 0; $i <= 7; $i++) {
            $at = $after->startOfDay()->addDays($i)->setTimeFromTimeString($this->time);
            if ($at > $after && in_array($at->dayOfWeek, $this->days, true)) {
                return $at->utc();
            }
        }

        return null;
    }

    public function toApp(): array
    {
        return $this->only(['id', 'summary', 'days', 'time', 'total', 'pickup', 'is_active', 'problem', 'note', 'address_id']) + [
            'store' => $this->store ? ['id' => $this->store->id, 'name' => $this->store->name, 'logo' => $this->store->logoUrl(), 'art' => $this->store->art, 'color' => $this->store->color] : null,
            'address' => $this->address?->full(), 'next_at' => $this->is_active ? $this->next_at?->toIso8601String() : null,
        ];
    }
}

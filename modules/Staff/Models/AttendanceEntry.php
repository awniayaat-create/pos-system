<?php

namespace Modules\Staff\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceEntry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['clock_in_at' => 'datetime', 'clock_out_at' => 'datetime', 'minutes' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Minutes worked, counting an open entry up to now. */
    public function workedMinutes(): int
    {
        return $this->minutes ?? (int) $this->clock_in_at->diffInMinutes(now());
    }

    public function toRow(): array
    {
        $tz = config('pos.timezone', 'UTC');

        return [
            'id' => $this->id, 'user_id' => $this->user_id, 'user' => $this->user?->name,
            'clock_in_at' => $this->clock_in_at->setTimezone($tz)->format('Y-m-d H:i'),
            'clock_out_at' => $this->clock_out_at?->setTimezone($tz)->format('Y-m-d H:i'),
            'minutes' => $this->workedMinutes(), 'open' => $this->clock_out_at === null,
            'source' => $this->source, 'note' => $this->note,
        ];
    }
}

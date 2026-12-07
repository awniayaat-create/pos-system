<?php

namespace Modules\Reservations\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Reservation extends Model
{
    public const ACTIVE = ['booked', 'confirmed', 'seated'];

    protected $guarded = ['id'];

    protected $casts = ['starts_at' => 'immutable_datetime', 'reminded_at' => 'datetime', 'deposit' => 'integer', 'party_size' => 'integer', 'duration' => 'integer'];

    protected static function booted(): void
    {
        static::creating(fn (self $r) => $r->token ??= Str::random(24));
    }

    public function endsAt(): CarbonImmutable
    {
        return $this->starts_at->addMinutes($this->duration);
    }

    public function toRow(array $tables = []): array
    {
        $tz = config('pos.timezone', 'UTC');
        $local = $this->starts_at->setTimezone($tz);

        return [
            'id' => $this->id, 'name' => $this->name, 'phone' => $this->phone, 'party_size' => $this->party_size,
            'date' => $local->toDateString(), 'time' => $local->format('H:i'), 'duration' => $this->duration,
            'ends' => $this->endsAt()->setTimezone($tz)->format('H:i'),
            'table_id' => $this->table_id, 'table' => $this->table_id ? ($tables[$this->table_id]['name'] ?? '#'.$this->table_id) : null,
            'status' => $this->status, 'source' => $this->source, 'occasion' => $this->occasion, 'deposit' => $this->deposit, 'note' => $this->note,
        ];
    }
}

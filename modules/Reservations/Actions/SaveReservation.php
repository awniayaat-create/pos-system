<?php

namespace Modules\Reservations\Actions;

use App\Core\Audit\Audit;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Reservations\Models\Reservation;
use Modules\Restaurant\Contracts\TableDirectory;

/**
 * Books a table: the time is typed in the shop's local time; a table cannot hold two active bookings that overlap.
 * Without a table, the smallest free table that seats the party is taken (or none, for the host to choose).
 */
class SaveReservation
{
    public function __construct(private TableDirectory $tables) {}

    public function __invoke(?Reservation $reservation, array $data, ?int $userId): Reservation
    {
        $tz = config('pos.timezone', 'UTC');
        $start = CarbonImmutable::parse($data['date'].' '.$data['time'], $tz)->utc();
        $duration = (int) ($data['duration'] ?? Setting::get('reservations.duration', 90));
        $end = $start->addMinutes($duration);

        return DB::transaction(function () use ($reservation, $data, $userId, $start, $duration, $end) {
            $tableId = $data['table_id'] ?? null;
            if ($tableId && $this->clashes((int) $tableId, $start, $end, $reservation?->id)) {
                throw ValidationException::withMessages(['table_id' => __('This table is booked at that time.')]);
            }
            if (! $tableId && ($data['auto_table'] ?? false)) {
                $tableId = collect($this->tables->tables())->filter(fn ($t) => $t['seats'] >= (int) $data['party_size'])->sortBy('seats')
                    ->first(fn ($t) => ! $this->clashes($t['id'], $start, $end, $reservation?->id))['id'] ?? null;
            }
            $reservation ??= new Reservation(['status' => 'booked', 'user_id' => $userId, 'source' => $data['source'] ?? 'phone']);
            $reservation->fill([
                'name' => $data['name'], 'phone' => $data['phone'] ?? null, 'party_size' => (int) $data['party_size'],
                'starts_at' => $start, 'duration' => $duration, 'table_id' => $tableId,
                'occasion' => $data['occasion'] ?? null, 'note' => $data['note'] ?? null,
                'deposit' => (int) ($data['deposit'] ?? $reservation->deposit ?? 0),
            ]);
            $reservation->save();
            Audit::log($reservation->wasRecentlyCreated ? 'reservation.created' : 'reservation.updated', $reservation, ['at' => $start->toIso8601String(), 'table' => $tableId], $userId);

            return $reservation;
        });
    }

    private function clashes(int $tableId, CarbonImmutable $start, CarbonImmutable $end, ?int $ignore): bool
    {
        return Reservation::where('table_id', $tableId)->whereIn('status', Reservation::ACTIVE)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))
            ->where('starts_at', '<', $end)->get()->contains(fn (Reservation $r) => $r->endsAt()->greaterThan($start));
    }
}

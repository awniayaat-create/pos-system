<?php

namespace Modules\Staff\Actions;

use App\Core\Audit\Audit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Staff\Models\AttendanceEntry;

/** Clocks a user in, or out when they are in. One open entry per user. */
class ClockInOut
{
    /** @return array{state: 'in'|'out', entry: AttendanceEntry} */
    public function __invoke(User $user, string $source = 'pos'): array
    {
        return DB::transaction(function () use ($user, $source) {
            $open = AttendanceEntry::where('user_id', $user->id)->whereNull('clock_out_at')->lockForUpdate()->latest('clock_in_at')->first();
            if ($open) {
                $now = now();
                $open->update(['clock_out_at' => $now, 'minutes' => (int) $open->clock_in_at->diffInMinutes($now)]);
                Audit::log('attendance.out', $open, ['minutes' => $open->minutes], $user->id);

                return ['state' => 'out', 'entry' => $open];
            }
            $entry = AttendanceEntry::create(['user_id' => $user->id, 'clock_in_at' => now(), 'source' => $source]);
            Audit::log('attendance.in', $entry, [], $user->id);

            return ['state' => 'in', 'entry' => $entry];
        });
    }
}

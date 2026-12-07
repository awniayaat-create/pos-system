<?php

namespace Modules\Staff\Actions;

use App\Core\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Staff\Models\AttendanceEntry;

/** A manager adds or fixes an entry (forgot to clock out…); written to the audit log. */
class SaveAttendance
{
    /** @param  array{user_id: int, clock_in_at: string, clock_out_at?: ?string, note?: ?string}  $data local times */
    public function __invoke(array $data, int $managerId, ?AttendanceEntry $entry = null): AttendanceEntry
    {
        $tz = config('pos.timezone', 'UTC');
        $in = CarbonImmutable::parse($data['clock_in_at'], $tz)->utc();
        $out = ! empty($data['clock_out_at']) ? CarbonImmutable::parse($data['clock_out_at'], $tz)->utc() : null;

        return DB::transaction(function () use ($data, $managerId, $entry, $in, $out) {
            $before = $entry?->only(['clock_in_at', 'clock_out_at']);
            $entry ??= new AttendanceEntry(['source' => 'manager']);
            $entry->fill([
                'user_id' => $data['user_id'], 'clock_in_at' => $in, 'clock_out_at' => $out,
                'minutes' => $out ? (int) $in->diffInMinutes($out) : null, 'note' => $data['note'] ?? null, 'edited_by' => $managerId,
            ])->save();
            Audit::log($before ? 'attendance.edited' : 'attendance.added', $entry, ['before' => $before, 'after' => $entry->only(['clock_in_at', 'clock_out_at'])], $managerId);

            return $entry;
        });
    }
}

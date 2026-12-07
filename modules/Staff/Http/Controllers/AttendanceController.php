<?php

namespace Modules\Staff\Http\Controllers;

use App\Core\Audit\Audit;
use App\Core\Permissions\Approvals;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Staff\Actions\ClockInOut;
use Modules\Staff\Actions\SaveAttendance;
use Modules\Staff\Models\AttendanceEntry;

class AttendanceController extends Controller
{
    /** At the cashier screen: the PIN says who is clocking in or out. */
    public function clock(Request $request, Approvals $approvals, ClockInOut $clock): JsonResponse
    {
        $data = $request->validate(['pin' => ['required', 'string', 'max:12']]);
        $user = $approvals->approverByPin($data['pin'], 'attendance.clock');
        $result = $clock($user);

        return response()->json([
            'state' => $result['state'],
            'user' => $user->only(['id', 'name']),
            'entry' => $result['entry']->toRow(),
        ]);
    }

    public function index(Request $request): Response
    {
        $tz = config('pos.timezone', 'UTC');
        $from = CarbonImmutable::parse($request->query('from', now($tz)->startOfMonth()->toDateString()), $tz)->startOfDay();
        $to = CarbonImmutable::parse($request->query('to', now($tz)->toDateString()), $tz)->endOfDay();
        $userId = $request->integer('user') ?: null;

        $entries = AttendanceEntry::with('user:id,name')->whereBetween('clock_in_at', [$from->utc(), $to->utc()])
            ->when($userId, fn ($q) => $q->where('user_id', $userId))->orderByDesc('clock_in_at')->limit(1000)->get();

        $totals = $entries->groupBy('user_id')->map(fn ($rows) => [
            'user_id' => $rows->first()->user_id, 'user' => $rows->first()->user?->name,
            'days' => $rows->map(fn ($e) => $e->clock_in_at->setTimezone(config('pos.timezone', 'UTC'))->toDateString())->unique()->count(),
            'minutes' => $rows->sum(fn ($e) => $e->workedMinutes()),
        ])->values();

        return Inertia::render('Staff::Attendance', [
            'entries' => $entries->map->toRow(),
            'totals' => $totals,
            'users' => User::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'user' => $userId],
            'present' => AttendanceEntry::with('user:id,name')->whereNull('clock_out_at')->orderBy('clock_in_at')->get()->map->toRow(),
        ]);
    }

    public function store(Request $request, SaveAttendance $save): RedirectResponse
    {
        $save($this->validated($request), $request->user()->id);

        return back()->with('success', __('Saved.'));
    }

    public function update(Request $request, AttendanceEntry $entry, SaveAttendance $save): RedirectResponse
    {
        $save($this->validated($request), $request->user()->id, $entry);

        return back()->with('success', __('Saved.'));
    }

    public function destroy(Request $request, AttendanceEntry $entry): RedirectResponse
    {
        Audit::log('attendance.deleted', $entry, $entry->toRow(), $request->user()->id);
        $entry->delete();

        return back()->with('success', __('Deleted.'));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'clock_in_at' => ['required', 'date'],
            'clock_out_at' => ['nullable', 'date', 'after:clock_in_at'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
    }
}

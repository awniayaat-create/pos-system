<?php

namespace Modules\Staff\Http\Controllers;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Staff\Models\AttendanceEntry;
use Modules\Staff\Models\StaffProfile;

/** Each employee: commission and salary, this month's hours, sales and commission. */
class StaffController extends Controller
{
    public function index(Request $request): Response
    {
        $tz = config('pos.timezone', 'UTC');
        $month = $request->query('month', now($tz)->format('Y-m'));
        $start = CarbonImmutable::parse($month.'-01', $tz)->startOfMonth();
        $end = $start->endOfMonth();

        $profiles = StaffProfile::all()->keyBy('user_id');
        $commissions = DB::table('staff_commissions')->whereBetween('local_date', [$start->toDateString(), $end->toDateString()])
            ->groupBy('user_id')->selectRaw('user_id, SUM(base) base, SUM(amount) amount, COUNT(*) orders')->get()->keyBy('user_id');
        $entries = AttendanceEntry::whereBetween('clock_in_at', [$start->utc(), $end->utc()])->get()->groupBy('user_id');

        $staff = User::where('is_active', true)->orderBy('name')->get(['id', 'name', 'role'])->map(function (User $u) use ($profiles, $commissions, $entries, $tz) {
            $p = $profiles[$u->id] ?? null;
            $rows = $entries[$u->id] ?? collect();

            return [
                'id' => $u->id, 'name' => $u->name, 'role' => $u->role,
                'commission_percent' => (string) (float) ($p->commission_percent ?? 0),
                'monthly_salary' => (int) ($p->monthly_salary ?? 0),
                'phone' => $p->phone ?? null,
                'minutes' => $rows->sum(fn ($e) => $e->workedMinutes()),
                'days' => $rows->map(fn ($e) => $e->clock_in_at->setTimezone($tz)->toDateString())->unique()->count(),
                'present' => $rows->contains(fn ($e) => $e->clock_out_at === null),
                'sales' => (int) ($commissions[$u->id]->base ?? 0),
                'commission' => (int) ($commissions[$u->id]->amount ?? 0),
            ];
        });

        return Inertia::render('Staff::Index', ['staff' => $staff, 'month' => $start->format('Y-m')]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'monthly_salary' => ['nullable', 'numeric', 'min:0'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);
        $profile = StaffProfile::updateOrCreate(['user_id' => $user->id], [
            'commission_percent' => $data['commission_percent'] ?? 0,
            'monthly_salary' => Money::fromMajor((string) ($data['monthly_salary'] ?? '0')),
            'phone' => $data['phone'] ?? null,
        ]);
        Audit::log('staff.profile_updated', $profile, $profile->only(['commission_percent', 'monthly_salary']));

        return back()->with('success', __('Saved.'));
    }
}

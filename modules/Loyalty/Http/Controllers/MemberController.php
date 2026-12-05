<?php

namespace Modules\Loyalty\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Loyalty\Models\LoyaltyAccount;
use Modules\Loyalty\Models\LoyaltyMove;
use Modules\Loyalty\Services\PointsLedger;
use Modules\Loyalty\Support\LoyaltyRules;

/** Customers' points: who has how many, their history, and manual corrections. */
class MemberController extends Controller
{
    public function index(Request $request, CustomerDirectory $customers): Response
    {
        $q = trim((string) $request->query('q', ''));
        $ids = $q !== '' ? array_map(fn ($c) => $c->id, $customers->search($q, 50)) : null;

        $accounts = LoyaltyAccount::query()
            ->when($ids !== null, fn ($w) => $w->whereIn('customer_id', $ids ?: [0]))
            ->orderByDesc('points')->paginate(30)->withQueryString();
        $names = $customers->findMany($accounts->pluck('customer_id')->all());

        $rules = LoyaltyRules::current();

        return Inertia::render('Loyalty::Members', [
            'members' => $accounts->through(fn (LoyaltyAccount $a) => [
                'customer_id' => $a->customer_id, 'name' => $names[$a->customer_id]->name ?? '#'.$a->customer_id,
                'phone' => $names[$a->customer_id]->phone ?? null, 'points' => $a->points, 'earned_total' => $a->earned_total,
                'value' => $a->points * $rules->pointValue,
            ]),
            'filters' => ['q' => $q],
            'rules' => $rules->toPos(),
            'totals' => ['points' => (int) LoyaltyAccount::sum('points'), 'members' => LoyaltyAccount::where('points', '>', 0)->count()],
            'canAdjust' => $request->user()->hasPermission('loyalty.adjust'),
        ]);
    }

    public function history(int $customer): JsonResponse
    {
        return response()->json(['moves' => LoyaltyMove::where('customer_id', $customer)->orderByDesc('id')->limit(100)->get()
            ->map(fn (LoyaltyMove $m) => ['id' => $m->id, 'points' => $m->points, 'reason' => $m->reason, 'note' => $m->note, 'at' => $m->created_at?->toIso8601String()])]);
    }

    public function searchCustomers(Request $request, CustomerDirectory $customers): JsonResponse
    {
        return response()->json(['customers' => array_map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone], $customers->search((string) $request->query('q', ''), 10))]);
    }

    public function adjust(Request $request, int $customer, PointsLedger $ledger, CustomerDirectory $customers): RedirectResponse
    {
        $data = $request->validate(['points' => ['required', 'integer', 'not_in:0', 'between:-1000000,1000000'], 'note' => ['required', 'string', 'max:255']]);
        abort_unless($customers->findMany([$customer]), 404);

        $ledger->post($customer, $data['points'], 'adjust', null, $request->user()->id, $data['note']);
        Audit::log('loyalty.adjusted', null, ['customer_id' => $customer] + $data);

        return back()->with('success', __('Points updated.'));
    }
}

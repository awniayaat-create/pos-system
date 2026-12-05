<?php

namespace Modules\BranchSync\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\BranchSync\Models\Branch;
use Modules\BranchSync\Models\BranchOrder;
use Modules\BranchSync\Services\BranchTokens;

/** Head office: every branch with today's sales, and one branch's orders, best sellers and stock. */
class BranchController extends Controller
{
    public function index(Request $request): Response
    {
        $today = now(config('pos.timezone', 'UTC'))->toDateString();
        $weekStart = now(config('pos.timezone', 'UTC'))->subDays(6)->toDateString();
        $sales = DB::table('branch_orders')->where('local_date', '>=', $weekStart)
            ->selectRaw('branch_id, SUM(total) as week, SUM(CASE WHEN local_date = ? THEN total ELSE 0 END) as today, SUM(CASE WHEN local_date = ? AND is_refund = ? THEN 1 ELSE 0 END) as orders_today', [$today, $today, false])
            ->groupBy('branch_id')->get()->keyBy('branch_id');

        $branches = Branch::orderBy('name')->get()->map(fn (Branch $b) => [
            'id' => $b->id, 'code' => $b->code, 'name' => $b->name, 'is_active' => $b->is_active,
            'last_seen_at' => $b->last_seen_at?->toIso8601String(),
            'stale' => ! $b->last_seen_at || $b->last_seen_at->lt(now()->subMinutes(15)),
            'pending' => $b->pending,
            'today' => (int) ($sales[$b->id]->today ?? 0),
            'orders_today' => (int) ($sales[$b->id]->orders_today ?? 0),
            'week' => (int) ($sales[$b->id]->week ?? 0),
        ]);

        return Inertia::render('BranchSync::Branches', [
            'branches' => $branches,
            'totals' => ['today' => $branches->sum('today'), 'week' => $branches->sum('week'), 'offline' => $branches->where('is_active', true)->where('stale', true)->count()],
            'canManage' => $request->user()->hasPermission('branches.manage'),
            'hqUrl' => url('/'),
        ]);
    }

    public function show(Request $request, Branch $branch): JsonResponse
    {
        $weekStart = now(config('pos.timezone', 'UTC'))->subDays(6)->toDateString();
        $q = trim((string) $request->query('q', ''));

        return response()->json([
            'orders' => BranchOrder::where('branch_id', $branch->id)->orderByDesc('ordered_at')->orderByDesc('id')->limit(15)->get()
                ->map(fn (BranchOrder $o) => ['number' => $o->number, 'total' => $o->total, 'is_refund' => $o->is_refund, 'ordered_at' => $o->ordered_at->toIso8601String(), 'payments' => $o->payments]),
            'top' => DB::table('branch_order_lines')->where('branch_id', $branch->id)->where('local_date', '>=', $weekStart)
                ->selectRaw('COALESCE(sku, name) as product, MAX(name) as name, SUM(quantity) as quantity, SUM(total) as total')
                ->groupByRaw('COALESCE(sku, name)')->orderByDesc('total')->limit(10)->get(),
            'stock' => DB::table('branch_stock')->where('branch_id', $branch->id)
                ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('sku', $q)))
                ->orderBy('quantity')->limit(50)->get(['sku', 'name', 'quantity']),
            'stock_at' => $branch->last_stock_at?->toIso8601String(),
        ]);
    }

    public function store(Request $request, BranchTokens $tokens): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('branches', 'code')],
            'name' => ['required', 'string', 'max:255'],
        ]);
        [$branch, $token] = $tokens->create($data['code'], $data['name']);
        Audit::log('branch.created', $branch, ['code' => $branch->code]);

        return response()->json(['id' => $branch->id, 'token' => $token]);
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'is_active' => ['boolean']]);
        $branch->update($data);
        Audit::log('branch.updated', $branch, $data);

        return back()->with('success', __('Saved.'));
    }

    public function renewToken(Branch $branch, BranchTokens $tokens): JsonResponse
    {
        $token = $tokens->renew($branch);
        Audit::log('branch.token_renewed', $branch);

        return response()->json(['token' => $token]);
    }
}

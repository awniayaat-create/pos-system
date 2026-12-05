<?php

namespace Modules\Installments\Http\Controllers;

use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Customers\Data\CustomerData;
use Modules\Installments\Models\InstallmentDue;
use Modules\Installments\Models\InstallmentPlan;
use Modules\Installments\Services\InstallmentPlans;
use Modules\Messaging\Contracts\MessageSender;

class InstallmentController extends Controller
{
    private function today(): string
    {
        return now(config('pos.timezone'))->toDateString();
    }

    public function index(Request $request, CustomerDirectory $customers, InstallmentPlans $plans): Response
    {
        $state = $request->query('state', 'active');
        $today = $this->today();
        $list = InstallmentPlan::query()
            ->withSum('dues as paid', 'paid')
            ->withSum(['dues as late' => fn ($q) => $q->whereNull('paid_at')->where('due_on', '<', $today)], DB::raw('amount - paid'))
            ->withMin(['dues as next_due' => fn ($q) => $q->whereNull('paid_at')], 'due_on')
            ->when($state === 'active', fn ($q) => $q->where('status', 'active'))
            ->when($state === 'overdue', fn ($q) => $q->where('status', 'active')->whereHas('dues', fn ($d) => $d->whereNull('paid_at')->where('due_on', '<', $today)))
            ->when($state === 'done', fn ($q) => $q->whereIn('status', ['done', 'cancelled']))
            ->orderByDesc('id')->paginate(30)->withQueryString();
        $names = $customers->findMany($list->pluck('customer_id')->unique()->all());

        return Inertia::render('Installments::Index', [
            'plans' => $list->through(fn (InstallmentPlan $p) => [
                'id' => $p->id, 'title' => $p->title, 'customer' => $names[$p->customer_id]->name ?? '#'.$p->customer_id, 'customer_id' => $p->customer_id,
                'phone' => $names[$p->customer_id]->phone ?? null,
                'total' => $p->total, 'paid' => (int) $p->paid, 'late' => (int) $p->late, 'next_due' => $p->next_due ? substr((string) $p->next_due, 0, 10) : null,
                'count' => $p->count, 'frequency' => $p->frequency, 'status' => $p->status,
            ]),
            'state' => $state,
            'overdue' => $plans->overdue(),
            'canManage' => $request->user()->hasPermission('installments.manage'),
            'step' => (int) Setting::get('pricing.cash_rounding', 0) ?: 250,
        ]);
    }

    public function customers(Request $request, CustomerDirectory $customers, InstallmentPlans $plans): JsonResponse
    {
        return response()->json(array_map(fn (CustomerData $c) => [
            'id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'balance' => $c->balance, 'uncovered' => $plans->uncovered($c->id),
        ], $customers->search((string) $request->query('q', ''), 10)));
    }

    public function store(Request $request, InstallmentPlans $plans): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'title' => ['required', 'string', 'max:255'],
            'total' => ['required', 'integer', 'min:1'],
            'count' => ['required', 'integer', 'min:1', 'max:120'],
            'frequency' => ['required', 'in:monthly,weekly'],
            'starts_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
            'step' => ['nullable', 'integer', 'min:0'],
        ]);
        $plans->create($data['customer_id'], $data['title'], $data['total'], $data['count'], $data['frequency'],
            CarbonImmutable::parse($data['starts_on']), $data['note'] ?? null, $request->user()->id, (int) ($data['step'] ?? 0));

        return back()->with('success', __('Installments saved.'));
    }

    public function show(InstallmentPlan $plan): JsonResponse
    {
        $today = $this->today();

        return response()->json(['dues' => $plan->dues->map(fn (InstallmentDue $d) => [
            'id' => $d->id, 'seq' => $d->seq, 'due_on' => $d->due_on->toDateString(), 'amount' => $d->amount, 'paid' => $d->paid,
            'paid_at' => $d->paid_at?->toIso8601String(), 'late' => ! $d->paid_at && $d->due_on->toDateString() < $today,
        ])]);
    }

    public function cancel(Request $request, InstallmentPlan $plan, InstallmentPlans $plans): RedirectResponse
    {
        $plans->cancel($plan, $request->user()->id);

        return back()->with('success', __('Installments cancelled. The debt stays on the customer\'s account.'));
    }

    public function remind(Request $request, InstallmentPlan $plan, CustomerDirectory $customers, MessageSender $sender): JsonResponse
    {
        $customer = $customers->findMany([$plan->customer_id])[$plan->customer_id] ?? abort(404);
        $due = $plan->dues()->whereNull('paid_at')->orderBy('due_on')->first() ?? abort(422, __('Nothing left to pay.'));
        $text = __('Hello :name, your installment for :title of :amount is due on :date. Thank you, :shop.', [
            'name' => $customer->name, 'title' => $plan->title, 'amount' => Money::format($due->left()),
            'date' => $due->due_on->toDateString(), 'shop' => $sender->shop(),
        ]);

        return response()->json($sender->send($customer->phone, $text, 'installment', $customer->id, $request->user()->id, forceLink: $request->boolean('link')));
    }
}

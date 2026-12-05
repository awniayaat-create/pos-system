<?php

namespace Modules\Installments\Services;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Installments\Models\InstallmentDue;
use Modules\Installments\Models\InstallmentPlan;

/**
 * Installments split part of a customer's debt into dated amounts. Money the customer
 * pays on their account settles the oldest unpaid installments first.
 */
class InstallmentPlans
{
    public function __construct(private CustomerDirectory $customers) {}

    /** What the customer owes that no active plan covers yet. */
    public function uncovered(int $customerId): int
    {
        $balance = $this->customers->findMany([$customerId])[$customerId]->balance ?? 0;
        $planned = (int) InstallmentDue::whereHas('plan', fn ($q) => $q->where('customer_id', $customerId)->where('status', 'active'))
            ->sum(DB::raw('amount - paid'));

        return max(0, $balance - $planned);
    }

    /** @return list<array{seq: int, due_on: string, amount: int}> */
    public function schedule(int $total, int $count, string $frequency, CarbonImmutable $startsOn, int $step = 0): array
    {
        // Equal parts, rounded to the cash step (250 IQD) with the last one taking what is left.
        $part = $step > 1 ? intdiv(intdiv($total, $count), $step) * $step : intdiv($total, $count);
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $amount = $i === $count - 1 ? $total - $part * ($count - 1) : $part;
            $date = $frequency === 'weekly' ? $startsOn->addWeeks($i) : $startsOn->addMonthsNoOverflow($i);
            $rows[] = ['seq' => $i + 1, 'due_on' => $date->toDateString(), 'amount' => $amount];
        }

        return $rows;
    }

    public function create(int $customerId, string $title, int $total, int $count, string $frequency, CarbonImmutable $startsOn, ?string $note, int $userId, int $step = 0): InstallmentPlan
    {
        if ($total <= 0 || $total > $this->uncovered($customerId)) {
            throw ValidationException::withMessages(['total' => __('The installments cannot be more than what the customer owes (:amount not yet in installments).', ['amount' => Money::format($this->uncovered($customerId))])]);
        }

        return DB::transaction(function () use ($customerId, $title, $total, $count, $frequency, $startsOn, $note, $userId, $step) {
            $plan = InstallmentPlan::create([
                'customer_id' => $customerId, 'title' => $title, 'total' => $total, 'count' => $count, 'frequency' => $frequency,
                'starts_on' => $startsOn, 'note' => $note, 'user_id' => $userId,
            ]);
            foreach ($this->schedule($total, $count, $frequency, $startsOn, $step) as $row) {
                $plan->dues()->create($row);
            }
            Audit::log('installments.created', $plan, ['customer_id' => $customerId, 'total' => $total, 'count' => $count], $userId);

            return $plan;
        });
    }

    /** A payment on the customer's account: oldest installments first. Returns what it settled. */
    public function settle(int $customerId, int $amount): int
    {
        return DB::transaction(function () use ($customerId, $amount) {
            $left = $amount;
            $dues = InstallmentDue::with('plan')->whereNull('paid_at')
                ->whereHas('plan', fn ($q) => $q->where('customer_id', $customerId)->where('status', 'active'))
                ->orderBy('due_on')->orderBy('id')->lockForUpdate()->get();
            foreach ($dues as $due) {
                if ($left <= 0) {
                    break;
                }
                $take = min($left, $due->left());
                $due->paid += $take;
                $left -= $take;
                if ($due->left() === 0) {
                    $due->paid_at = now();
                }
                $due->save();
            }
            foreach ($dues->pluck('plan')->unique('id') as $plan) {
                if (! $plan->dues()->whereNull('paid_at')->exists()) {
                    $plan->update(['status' => 'done']);
                }
            }

            return $amount - $left;
        });
    }

    public function cancel(InstallmentPlan $plan, int $userId): void
    {
        $plan->update(['status' => 'cancelled']);
        Audit::log('installments.cancelled', $plan, [], $userId);
    }

    /** @return array{count: int, amount: int} unpaid installments past their date */
    public function overdue(): array
    {
        $row = InstallmentDue::whereNull('paid_at')->where('due_on', '<', now(config('pos.timezone'))->toDateString())
            ->whereHas('plan', fn ($q) => $q->where('status', 'active'))
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(amount - paid), 0) as a')->first();

        return ['count' => (int) $row->c, 'amount' => (int) $row->a];
    }
}

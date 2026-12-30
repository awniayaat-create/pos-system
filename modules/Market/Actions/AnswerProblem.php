<?php

namespace Modules\Market\Actions;

use App\Core\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Modules\Market\Models\Coupon;
use Modules\Market\Models\Notice;
use Modules\Market\Models\Problem;
use Modules\Market\Services\Notices;

/** The manager's answer reaches the customer in the app, with money off their next order when it is owed. */
class AnswerProblem
{
    public function __construct(private Notices $notices) {}

    public function __invoke(Problem $problem, string $answer, int $amount): Problem
    {
        return DB::transaction(function () use ($problem, $answer, $amount) {
            $problem = Problem::with('account')->lockForUpdate()->findOrFail($problem->id);
            $this->notices->speak(function () use ($problem, $answer, $amount) {
                if ($amount > 0 && ! $problem->coupon_id && $problem->account) {
                    $problem->coupon_id = Coupon::issueFood($problem->account, __('To make it up to you'), $amount, 0, 60)->id;
                }
                $problem->fill(['answer' => $answer, 'state' => 'solved'])->save();
                if ($problem->account_id) {
                    Notice::tell($problem->account_id, 'problem', __('We answered your problem'), $answer, $problem->order_uuid);
                }
            });
            Audit::log('market_problem.solved', $problem, ['order' => $problem->order_uuid, 'amount' => $problem->coupon?->amount]);

            return $problem;
        });
    }
}

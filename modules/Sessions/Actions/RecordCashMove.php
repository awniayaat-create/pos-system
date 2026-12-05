<?php

namespace Modules\Sessions\Actions;

use App\Core\Audit\Audit;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Sessions\Models\CashMove;
use Modules\Sessions\Models\PosSession;

/** Cash put into or taken out of the drawer outside a sale (float, expenses, safe drop). */
class RecordCashMove
{
    public function __invoke(PosSession $session, User $user, string $type, int $amount, string $reason, ?User $approver = null): CashMove
    {
        if (! $session->isOpen()) {
            throw ValidationException::withMessages(['session' => __('The session is closed.')]);
        }
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount above zero.')]);
        }

        $move = $session->cashMoves()->create([
            'type' => $type === 'in' ? 'in' : 'out',
            'amount' => $amount,
            'reason' => $reason,
            'user_id' => $user->id,
            'approved_by' => $approver?->id,
        ]);
        Audit::log("cash.{$move->type}", $session, ['amount' => $amount, 'reason' => $reason], $user->id, $approver?->id);

        return $move;
    }
}

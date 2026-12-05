<?php

namespace Modules\Sessions\Actions;

use App\Core\Audit\Audit;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sessions\Events\SessionClosed;
use Modules\Sessions\Models\Device;
use Modules\Sessions\Models\PosSession;
use Modules\Sessions\Services\SessionReport;

class CloseSession
{
    public function __construct(private SessionReport $report) {}

    /**
     * @param  ?string  $deviceUuid  the device that closes (it has just sent its orders)
     * @param  bool  $force  close although other devices still hold orders (needs sessions.force_close)
     */
    public function __invoke(PosSession $session, User $user, int $countedCash, ?string $reason = null, ?string $deviceUuid = null, bool $force = false): PosSession
    {
        return DB::transaction(function () use ($session, $user, $countedCash, $reason, $deviceUuid, $force) {
            $session = PosSession::whereKey($session->id)->lockForUpdate()->with('config')->first();
            if (! $session->isOpen()) {
                throw ValidationException::withMessages(['session' => __('The session is already closed.')]);
            }

            $report = $this->report->build($session);
            if ($report['pending_orders'] > 0) {
                throw ValidationException::withMessages(['session' => __('Some orders of this session are not synced yet.')]);
            }

            // Another screen of this register still holds paid orders: closing now would leave them out of the Z report.
            $holding = Device::holdingOrders($session->id, $deviceUuid)->get();
            if ($holding->isNotEmpty() && ! ($force && $user->hasPermission('sessions.force_close'))) {
                throw ValidationException::withMessages(['devices' => __('Devices still hold orders of this session: :list', [
                    'list' => $holding->map(fn (Device $d) => ($d->name ?: mb_substr($d->uuid, 0, 8)).' ('.$d->pending.')')->implode(', '),
                ])]);
            }
            if ($holding->isNotEmpty()) {
                Audit::log('session.force_closed', $session, ['devices' => $holding->pluck('pending', 'uuid')->all()], $user->id);
            }

            $difference = $countedCash - $report['cash']['expected'];
            $allowed = (int) Setting::get('sessions.max_difference', 0);
            if (abs($difference) > $allowed && blank($reason)) {
                throw ValidationException::withMessages(['reason' => __('Explain the cash difference before closing.')]);
            }

            $session->update([
                'state' => PosSession::CLOSED,
                'closed_by' => $user->id,
                'closed_at' => now(),
                'closing_cash_expected' => $report['cash']['expected'],
                'closing_cash_counted' => $countedCash,
                'difference' => $difference,
                'difference_reason' => $reason,
            ]);
            $summary = $this->report->build($session->fresh(['config', 'opener', 'closer']));
            $session->update(['closing_summary' => $summary]);

            Audit::log('session.closed', $session, ['expected' => $report['cash']['expected'], 'counted' => $countedCash, 'difference' => $difference], $user->id);
            SessionClosed::dispatch($session->toData(), $summary);

            return $session;
        });
    }
}

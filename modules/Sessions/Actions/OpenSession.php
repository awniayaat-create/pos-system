<?php

namespace Modules\Sessions\Actions;

use App\Core\Audit\Audit;
use App\Core\Subscription\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sessions\Events\SessionOpened;
use Modules\Sessions\Models\PosConfig;
use Modules\Sessions\Models\PosSession;

class OpenSession
{
    public function __invoke(PosConfig $config, User $user, int $openingCash): PosSession
    {
        if (! $config->is_active) {
            throw ValidationException::withMessages(['config' => __('This register is switched off.')]);
        }
        $subscription = app(Subscription::class)->status();
        if ($subscription['registers'] !== null
            && PosSession::where('state', PosSession::OPENED)->where('pos_config_id', '!=', $config->id)->count() >= $subscription['registers']) {
            throw ValidationException::withMessages(['config' => __('Your plan allows :n open registers at a time. Close another one or upgrade the plan.', ['n' => $subscription['registers']])]);
        }

        $session = DB::transaction(function () use ($config, $user, $openingCash) {
            // Lock the register so two people cannot open it at the same moment.
            $config = PosConfig::whereKey($config->id)->lockForUpdate()->first();
            if ($existing = $config->openSession()->first()) {
                return $existing;
            }

            $session = PosSession::create([
                'pos_config_id' => $config->id,
                'number' => (int) PosSession::where('pos_config_id', $config->id)->max('number') + 1,
                'state' => PosSession::OPENED,
                'opened_by' => $user->id,
                'opened_at' => now(),
                'opening_cash' => max(0, $openingCash),
            ]);
            Audit::log('session.opened', $session, ['opening_cash' => $session->opening_cash], $user->id);
            SessionOpened::dispatch($session->load('config')->toData());

            return $session;
        });

        return $session->load('config');
    }
}

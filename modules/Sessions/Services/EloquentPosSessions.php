<?php

namespace Modules\Sessions\Services;

use App\Models\User;
use Modules\Sessions\Actions\RecordCashMove;
use Modules\Sessions\Contracts\PosSessions;
use Modules\Sessions\Data\ConfigData;
use Modules\Sessions\Data\SessionData;
use Modules\Sessions\Models\PosConfig;
use Modules\Sessions\Models\PosSession;

class EloquentPosSessions implements PosSessions
{
    public function session(int $id): ?SessionData
    {
        return PosSession::with('config')->find($id)?->toData();
    }

    public function config(int $id): ?ConfigData
    {
        return PosConfig::find($id)?->toData();
    }

    public function openSessionFor(int $configId): ?SessionData
    {
        return PosSession::with('config')->where('pos_config_id', $configId)->where('state', PosSession::OPENED)->first()?->toData();
    }

    public function addCashMove(int $sessionId, string $type, int $amount, string $reason, int $userId): void
    {
        app(RecordCashMove::class)(PosSession::findOrFail($sessionId), User::findOrFail($userId), $type, $amount, $reason);
    }

    public function registers(bool $activeOnly = true): array
    {
        return PosConfig::query()
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->with('openSession.opener:id,name', 'openSession.config')
            ->orderBy('code')
            ->get()
            ->map(fn (PosConfig $c) => [
                'config' => $c->toData(),
                'is_active' => $c->is_active,
                'open_session' => $c->openSession?->toData(),
                'opened_by' => $c->openSession?->opener?->name,
            ])->all();
    }
}

<?php

namespace Modules\Sessions\Contracts;

use Modules\Sessions\Data\ConfigData;
use Modules\Sessions\Data\SessionData;

/** How other modules read registers and sessions. */
interface PosSessions
{
    public function session(int $id): ?SessionData;

    public function config(int $id): ?ConfigData;

    public function openSessionFor(int $configId): ?SessionData;

    /**
     * Cash in or out of an open session's drawer recorded by another module
     * (a customer paying a debt, for example). Throws when the session is closed.
     *
     * @param  'in'|'out'  $type
     */
    public function addCashMove(int $sessionId, string $type, int $amount, string $reason, int $userId): void;

    /**
     * Registers with their open session, if any.
     *
     * @return list<array{config: ConfigData, is_active: bool, open_session: ?SessionData, opened_by: ?string}>
     */
    public function registers(bool $activeOnly = true): array;
}

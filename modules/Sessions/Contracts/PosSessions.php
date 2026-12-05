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
     * Registers with their open session, if any.
     *
     * @return list<array{config: ConfigData, is_active: bool, open_session: ?SessionData, opened_by: ?string}>
     */
    public function registers(bool $activeOnly = true): array;
}

<?php

namespace Modules\Sessions\Data;

use Carbon\CarbonImmutable;

final class SessionData
{
    public function __construct(
        public readonly int $id,
        public readonly int $configId,
        public readonly string $configCode,
        public readonly int $number,
        public readonly string $state,
        public readonly int $openedBy,
        public readonly CarbonImmutable $openedAt,
    ) {}

    public function isOpen(): bool
    {
        return $this->state === 'opened';
    }

    public function name(): string
    {
        return sprintf('%s-%04d', $this->configCode, $this->number);
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id, 'config_id' => $this->configId, 'number' => $this->number, 'name' => $this->name(),
            'state' => $this->state, 'opened_by' => $this->openedBy, 'opened_at' => $this->openedAt->toIso8601String(),
        ];
    }
}

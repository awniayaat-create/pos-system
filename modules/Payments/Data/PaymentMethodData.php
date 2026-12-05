<?php

namespace Modules\Payments\Data;

use Modules\Payments\Enums\PaymentType;

final class PaymentMethodData
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly PaymentType $type,
        public readonly bool $isActive,
        public readonly ?string $currency = null,
    ) {}

    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'type' => $this->type->value, 'is_active' => $this->isActive, 'currency' => $this->currency];
    }
}

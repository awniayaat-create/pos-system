<?php

namespace Modules\Customers\Data;

final class CustomerData
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly ?string $phone,
        public readonly bool $allowCredit,
        public readonly int $creditLimit,
        public readonly int $balance,
        public readonly bool $isActive,
    ) {}

    public function toArray(): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'phone' => $this->phone,
            'allow_credit' => $this->allowCredit, 'credit_limit' => $this->creditLimit, 'balance' => $this->balance,
        ];
    }
}

<?php

namespace Modules\Catalog\Data;

/** A tax as other modules see it. amount: percent rate ("15") or minor units per unit (fixed). */
final class TaxData
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $type,
        public readonly string $amount,
        public readonly bool $priceInclude,
    ) {}

    /** @return array{id: int, name: string, type: string, amount: string, price_include: bool} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'type' => $this->type, 'amount' => $this->amount, 'price_include' => $this->priceInclude];
    }
}

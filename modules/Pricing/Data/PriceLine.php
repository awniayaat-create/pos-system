<?php

namespace Modules\Pricing\Data;

/**
 * One line to price. unitPrice is the shelf price in minor units (tax included
 * when its taxes are price_include). quantity is a decimal string ("1.250"),
 * negative for refunds.
 *
 * @phpstan-type Tax array{id?: int, type: string, amount: string, price_include: bool}
 */
final class PriceLine
{
    /** @param  list<array{id?: int, type: string, amount: string, price_include: bool}>  $taxes */
    public function __construct(
        public readonly int $unitPrice,
        public readonly string $quantity,
        public readonly array $taxes = [],
        public readonly string $discountPercent = '0',
        // A fixed discount on the line (promotions such as "buy 2 get 1"), positive, in minor units.
        public readonly int $discountAmount = 0,
    ) {}

    public static function fromArray(array $line): self
    {
        return new self((int) $line['unit_price'], (string) $line['quantity'], $line['taxes'] ?? [], (string) ($line['discount_percent'] ?? '0'), (int) ($line['discount_amount'] ?? 0));
    }
}

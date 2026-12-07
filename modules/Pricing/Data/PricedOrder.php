<?php

namespace Modules\Pricing\Data;

/**
 * The result of pricing an order. Every amount is in minor units.
 * Per line: gross (price × qty), discount (line + share of order discount),
 * subtotal (without tax), tax, total (what the customer pays for it),
 * taxes (per tax id). service is the service charge on top of the lines.
 */
final class PricedOrder
{
    /**
     * @param  list<array{gross: int, discount: int, subtotal: int, tax: int, total: int, taxes: list<array{id: int|null, amount: int, base: int}>}>  $lines
     */
    public function __construct(
        public readonly array $lines,
        public readonly int $subtotal,
        public readonly int $tax,
        public readonly int $discount,
        public readonly int $service,
        public readonly int $rounding,
        public readonly int $total,
    ) {}

    public function toArray(): array
    {
        return [
            'lines' => $this->lines,
            'subtotal' => $this->subtotal,
            'tax' => $this->tax,
            'discount' => $this->discount,
            'service' => $this->service,
            'rounding' => $this->rounding,
            'total' => $this->total,
        ];
    }
}

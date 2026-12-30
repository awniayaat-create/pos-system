<?php

namespace Modules\Channels\Data;

use Carbon\CarbonImmutable;

/** A delivery or phone order as other modules (call center, drivers) see it. */
final class ChannelOrderData
{
    /** @param  list<array{key: string, product_id: int, name: string, quantity: string, unit_price: int, note: string, options?: list<array{id: int, name: string, price: int}>, fee?: bool}>  $lines
     * @param  array<string, ?string>  $times  when it was accepted, ready, out, delivered and cancelled (ISO 8601) */
    public function __construct(
        public readonly string $uuid,
        public readonly string $number,
        public readonly string $channel,
        public readonly string $channelName,
        public readonly string $state,
        public readonly ?int $customerId,
        public readonly ?string $customerName,
        public readonly ?string $customerPhone,
        public readonly ?string $address,
        public readonly ?float $lat,
        public readonly ?float $lng,
        public readonly array $lines,
        public readonly int $total,
        public readonly bool $prepaid,
        public readonly bool $paid,
        public readonly ?string $courier,
        public readonly ?string $note,
        public readonly ?string $externalId,
        public readonly CarbonImmutable $placedAt,
        public readonly ?CarbonImmutable $dueAt = null,
        public readonly string $channelKind = 'app',
        public readonly ?string $cancelReason = null,
        public readonly array $times = [],
    ) {}

    /** What is paid for the delivery itself. */
    public function fee(): int
    {
        return (int) array_sum(array_map(fn ($l) => ! empty($l['fee']) ? (int) $l['unit_price'] : 0, $this->lines));
    }

    public function toArray(): array
    {
        return [
            'uuid' => $this->uuid, 'number' => $this->number, 'channel' => $this->channel, 'channel_name' => $this->channelName,
            'state' => $this->state, 'customer_id' => $this->customerId, 'customer_name' => $this->customerName,
            'customer_phone' => $this->customerPhone, 'address' => $this->address, 'lat' => $this->lat, 'lng' => $this->lng,
            'lines' => $this->lines, 'total' => $this->total, 'prepaid' => $this->prepaid, 'paid' => $this->paid,
            'courier' => $this->courier, 'note' => $this->note, 'external_id' => $this->externalId,
            'placed_at' => $this->placedAt->toIso8601String(), 'due_at' => $this->dueAt?->toIso8601String(),
        ];
    }
}

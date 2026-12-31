<?php

namespace Modules\Channels\Contracts;

use Carbon\CarbonImmutable;
use Modules\Channels\Data\ChannelOrderData;
use Modules\Channels\Support\ChannelOrderRejected;

/** How the call center and the drivers place and move delivery orders. */
interface ChannelOrders
{
    /**
     * @param  array{external_id?: ?string, customer_id?: ?int, customer_name?: ?string, customer_phone?: ?string, address?: ?string, lat?: ?float, lng?: ?float, note?: ?string, prepaid?: bool, due_at?: ?string, delivery_fee?: bool, delivery_fee_amount?: int, service_only?: bool, discount?: int, lines: list<array{product_id?: int, sku?: string, quantity: string|int|float, note?: ?string, option_ids?: list<int>}>}  $order
     *                                                                                                                                                                                                                                                                                                                                                                                                                                    delivery_fee_amount replaces the fee product's own price (fees by distance); service_only orders carry just the fee (an errand); discount is money off the items, shared between them
     *
     * @throws ChannelOrderRejected
     */
    public function place(string $channel, array $order, ?int $userId = null): ChannelOrderData;

    public function find(string $uuid): ?ChannelOrderData;

    /** @return list<ChannelOrderData> orders still being worked on, oldest first */
    public function open(?string $channel = null): array;

    /** @return list<ChannelOrderData> a caller's last orders, newest first (the call center repeats them) */
    public function forPhone(string $phone, int $limit = 5): array;

    /** @return list<ChannelOrderData> today's orders of one channel, newest first */
    public function today(string $channel): array;

    /**
     * @param  list<string>  $uuids
     * @return array<string, ChannelOrderData> keyed by uuid
     */
    public function findMany(array $uuids): array;

    /** Taken by the shop: goes to the kitchen. @throws ChannelOrderRejected */
    public function acceptOrder(string $uuid, ?string $by = null): ChannelOrderData;

    /** Packed and waiting for its driver (or the customer). @throws ChannelOrderRejected */
    public function markReady(string $uuid): ChannelOrderData;

    /** @throws ChannelOrderRejected once it left the shop or was paid */
    public function cancelOrder(string $uuid, string $reason, ?int $userId = null): ChannelOrderData;

    /** Takes unpaid sample orders away for good, telling the kitchen about the ones it has. Paid ones stay. @param list<string> $uuids */
    public function discard(array $uuids): int;

    /** Handed to a driver or the app's courier. */
    public function dispatch(string $uuid, string $courier): ChannelOrderData;

    public function delivered(string $uuid): ChannelOrderData;

    /**
     * Takes in an order the customer has already placed and agreed to elsewhere (the store's page in the Wameed app).
     * It is never turned away: each line keeps its own price, sold out or busy does not stop it, and an item the shop no
     * longer has is sold as "other item" with its name in the note.
     *
     * @param  array{external_id: string, customer_name?: ?string, customer_phone?: ?string, address?: ?string, note?: ?string, prepaid?: bool, due_at?: ?string, discount?: int, lines: list<array{product_id: ?int, name: string, unit_price: int, quantity: string|int|float, note?: ?string}>}  $order
     */
    public function takeIn(string $channel, array $order): ChannelOrderData;

    /** An app's own number for an order → the order here. */
    public function findExternal(string $channel, string $externalId): ?ChannelOrderData;

    /** Until when the shop said "busy" on a channel; null when it takes orders. */
    public function pausedUntil(string $channel): ?CarbonImmutable;

    /** The payment method that orders already paid on a channel are recorded with. */
    public function payWith(string $channel, ?int $methodId): void;

    public function paidWith(string $channel): ?int;

    /** Makes a channel another module needs (self-ordering at the tables) if it is not there yet. */
    public function ensureChannel(string $code, string $name, string $kind = 'web', ?string $color = null): void;
}

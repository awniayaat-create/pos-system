<?php

namespace Modules\Channels\Contracts;

use Modules\Channels\Data\ChannelOrderData;
use Modules\Channels\Support\ChannelOrderRejected;

/** How the call center and the drivers place and move delivery orders. */
interface ChannelOrders
{
    /**
     * @param  array{external_id?: ?string, customer_id?: ?int, customer_name?: ?string, customer_phone?: ?string, address?: ?string, lat?: ?float, lng?: ?float, note?: ?string, prepaid?: bool, due_at?: ?string, delivery_fee?: bool, lines: list<array{product_id?: int, sku?: string, quantity: string|int|float, note?: ?string}>}  $order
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

    /** Handed to a driver or the app's courier. */
    public function dispatch(string $uuid, string $courier): ChannelOrderData;

    public function delivered(string $uuid): ChannelOrderData;

    /** Makes a channel another module needs (self-ordering at the tables) if it is not there yet. */
    public function ensureChannel(string $code, string $name, string $kind = 'web', ?string $color = null): void;
}

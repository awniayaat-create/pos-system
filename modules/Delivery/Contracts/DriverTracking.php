<?php

namespace Modules\Delivery\Contracts;

/** Who carries an order and where they are, for the customer who waits for it. */
interface DriverTracking
{
    /**
     * The place is only given while the order is on its way, and only when the phone sent it recently.
     *
     * @return array{name: string, phone: ?string, lat: ?float, lng: ?float, at: ?string}|null null when no driver of the shop has it
     */
    public function forOrder(string $uuid): ?array;
}

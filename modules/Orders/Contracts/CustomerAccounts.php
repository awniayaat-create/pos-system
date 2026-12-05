<?php

namespace Modules\Orders\Contracts;

/**
 * What an order needs to know about customers. The Customers module binds
 * the real one; without it any customer id is accepted and credit is unlimited.
 */
interface CustomerAccounts
{
    public function exists(int $customerId): bool;

    /** How much more this customer may owe; null when there is no limit. */
    public function creditAvailable(int $customerId): ?int;
}

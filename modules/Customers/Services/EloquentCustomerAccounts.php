<?php

namespace Modules\Customers\Services;

use Modules\Customers\Models\Customer;
use Modules\Orders\Contracts\CustomerAccounts;

/** Tells the Orders module which customers exist and how much credit they have left. */
class EloquentCustomerAccounts implements CustomerAccounts
{
    public function exists(int $customerId): bool
    {
        return Customer::whereKey($customerId)->exists();
    }

    public function creditAvailable(int $customerId): ?int
    {
        $customer = Customer::find($customerId);

        return $customer ? $customer->creditAvailable() : 0;
    }
}

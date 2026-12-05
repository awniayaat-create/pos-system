<?php

namespace Modules\Orders\Services;

use Modules\Orders\Contracts\CustomerAccounts;

class NoCustomerAccounts implements CustomerAccounts
{
    public function exists(int $customerId): bool
    {
        return true;
    }

    public function creditAvailable(int $customerId): ?int
    {
        return null;
    }
}

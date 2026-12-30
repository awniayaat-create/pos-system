<?php

namespace Modules\Orders\Services;

use Modules\Orders\Contracts\AgreedPrices;

/** Without a module that takes orders ahead, nothing was promised. */
class NoAgreedPrices implements AgreedPrices
{
    public function forOrder(string $uuid): array
    {
        return [];
    }

    public function discountsForOrder(string $uuid): array
    {
        return [];
    }
}

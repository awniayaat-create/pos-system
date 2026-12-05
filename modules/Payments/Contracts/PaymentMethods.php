<?php

namespace Modules\Payments\Contracts;

use Modules\Payments\Data\PaymentMethodData;

interface PaymentMethods
{
    /** @return array<int, PaymentMethodData> active methods keyed by id, in display order */
    public function active(): array;

    /** @return array<int, PaymentMethodData> every method (for history), keyed by id */
    public function all(): array;

    public function find(int $id): ?PaymentMethodData;
}

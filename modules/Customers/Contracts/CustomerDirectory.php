<?php

namespace Modules\Customers\Contracts;

use Modules\Customers\Data\CustomerData;

/** Customers as other modules may read them. */
interface CustomerDirectory
{
    /** @return array<int, CustomerData> keyed by id */
    public function findMany(array $ids): array;

    /** @return list<CustomerData> by name or phone */
    public function search(string $query, int $limit = 20): array;
}

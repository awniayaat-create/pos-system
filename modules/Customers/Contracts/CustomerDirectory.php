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

    /** By phone, whatever way it was typed (0770…, +964 770…): the last 10 digits decide. */
    public function findByPhone(string $phone): ?CustomerData;

    /** A new customer, e.g. from a phone order. */
    public function create(string $name, ?string $phone = null, ?string $address = null): CustomerData;
}

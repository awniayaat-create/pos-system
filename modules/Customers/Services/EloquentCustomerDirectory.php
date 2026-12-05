<?php

namespace Modules\Customers\Services;

use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Customers\Models\Customer;

class EloquentCustomerDirectory implements CustomerDirectory
{
    public function findMany(array $ids): array
    {
        return Customer::whereKey($ids)->get()->mapWithKeys(fn (Customer $c) => [$c->id => $c->toData()])->all();
    }

    public function search(string $query, int $limit = 20): array
    {
        $q = trim($query);

        return Customer::where('is_active', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")))
            ->orderBy('name')->limit($limit)->get()->map->toData()->all();
    }
}

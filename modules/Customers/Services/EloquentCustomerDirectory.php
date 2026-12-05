<?php

namespace Modules\Customers\Services;

use App\Core\Audit\Audit;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Customers\Data\CustomerData;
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

    public function findByPhone(string $phone): ?CustomerData
    {
        $digits = substr(preg_replace('/\D+/', '', $phone), -10);
        if (strlen($digits) < 7) {
            return null;
        }
        $candidates = Customer::where('is_active', true)->where('phone', 'like', '%'.substr($digits, -4))->get();

        return $candidates->first(fn (Customer $c) => substr(preg_replace('/\D+/', '', (string) $c->phone), -10) === $digits)?->toData();
    }

    public function create(string $name, ?string $phone = null, ?string $address = null): CustomerData
    {
        $customer = Customer::create(['name' => $name, 'phone' => $phone, 'address' => $address, 'is_active' => true]);
        Audit::log('customer.created', $customer, ['from' => 'directory']);

        return $customer->toData();
    }
}

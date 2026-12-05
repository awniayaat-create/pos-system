<?php

namespace Modules\Customers\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Customers\Models\Customer;

/** @extends Factory<Customer> */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        return ['name' => fake()->name(), 'phone' => '07'.fake()->numerify('#########'), 'is_active' => true];
    }

    public function credit(int $limit = 0): static
    {
        return $this->state(['allow_credit' => true, 'credit_limit' => $limit]);
    }
}

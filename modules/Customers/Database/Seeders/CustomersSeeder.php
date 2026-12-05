<?php

namespace Modules\Customers\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Customers\Models\Customer;

class CustomersSeeder extends Seeder
{
    public function run(): void
    {
        Customer::create(['name' => 'أبو علي', 'phone' => '07701234567', 'allow_credit' => true, 'credit_limit' => 500000]);
        Customer::create(['name' => 'مطعم الرافدين', 'phone' => '07801112233', 'allow_credit' => true, 'credit_limit' => 0, 'address' => 'بغداد - الكرادة']);
        Customer::create(['name' => 'سارة محمد', 'phone' => '07501239876']);
    }
}

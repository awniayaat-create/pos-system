<?php

namespace Modules\Currencies\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Modules\Currencies\Services\ExchangeRates;

class CurrenciesSeeder extends Seeder
{
    public function run(ExchangeRates $rates): void
    {
        $rates->set('USD', '1310', User::where('email', 'owner@nuqta.test')->value('id'), 'Demo rate');
    }
}

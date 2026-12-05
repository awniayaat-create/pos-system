<?php

namespace Database\Seeders;

use App\Core\Modules\ModuleRegistry;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * A demo installation: an owner and one user per role, then every enabled
     * module's own seeder (modules/<Name>/database/seeders/<Name>Seeder.php).
     */
    public function run(): void
    {
        User::updateOrCreate(['email' => 'owner@nuqta.test'], ['name' => 'Owner', 'password' => 'password', 'role' => 'owner', 'pin' => '0000']);
        User::updateOrCreate(['email' => 'manager@nuqta.test'], ['name' => 'Manager', 'password' => 'password', 'role' => 'manager', 'pin' => '1111']);
        User::updateOrCreate(['email' => 'cashier@nuqta.test'], ['name' => 'Cashier', 'password' => 'password', 'role' => 'cashier', 'pin' => '2222']);
        User::updateOrCreate(['email' => 'waiter@nuqta.test'], ['name' => 'Waiter', 'password' => 'password', 'role' => 'waiter', 'pin' => '3333']);

        foreach (app(ModuleRegistry::class)->enabled() as $module) {
            $seeder = "Modules\\{$module->name}\\Database\\Seeders\\{$module->name}Seeder";
            if (class_exists($seeder)) {
                $this->call($seeder);
            }
        }
    }
}

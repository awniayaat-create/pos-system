<?php

namespace App\Console\Commands;

use App\Core\Audit\Audit;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Demo shop on a live server: the demo products, registers and accounts (cashier, manager, waiter),
 * with passwords made up here instead of "password", since the site is on the internet.
 */
class LoadDemo extends Command
{
    protected $signature = 'pos:demo {--keep-passwords : Leave the demo accounts on "password" (local only)}';

    protected $description = 'Load the demo shop (products, registers, demo accounts) with random passwords.';

    public const ACCOUNTS = ['cashier@nuqta.test', 'manager@nuqta.test', 'waiter@nuqta.test', 'owner@nuqta.test', 'driver@nuqta.test', 'restaurant@nuqta.test'];

    public function handle(): int
    {
        $this->call('db:seed', ['--force' => true]);
        if ($this->option('keep-passwords')) {
            return self::SUCCESS;
        }

        $rows = [];
        foreach (User::whereIn('email', self::ACCOUNTS)->get() as $user) {
            $password = Str::password(12, symbols: false);
            $user->update(['password' => $password]);
            Audit::log('user.demo_password', $user, ['by' => 'console']);
            $rows[] = [$user->role, $user->email, $password, $user->pin];
        }
        $this->table(['Role', 'Email', 'Password', 'PIN'], $rows);

        return self::SUCCESS;
    }
}

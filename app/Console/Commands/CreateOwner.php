<?php

namespace App\Console\Commands;

use App\Core\Audit\Audit;
use App\Core\Permissions\Roles;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * The first account of a new server (deploy/aws/install.sh), or a forgotten owner password.
 * Prints the password once when it makes one up.
 */
class CreateOwner extends Command
{
    protected $signature = 'pos:owner {email} {--name=Owner} {--password= : Leave empty to make one up} {--if-none : Do nothing when users exist}';

    protected $description = 'Create the owner account, or reset its password.';

    public function handle(): int
    {
        if ($this->option('if-none') && User::exists()) {
            $this->info('Users exist: nothing to do.');

            return self::SUCCESS;
        }
        $email = strtolower(trim($this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Not an email address.');

            return self::INVALID;
        }
        $password = $this->option('password') ?: Str::password(14, symbols: false);
        $user = User::updateOrCreate(['email' => $email], ['name' => $this->option('name'), 'password' => $password, 'role' => Roles::OWNER]);
        Audit::log('user.owner_set', $user, ['by' => 'console']);

        $this->info("Owner: {$email}");
        if (! $this->option('password')) {
            $this->line("Password: {$password}");
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Core\Subscription\SubscriptionCode;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Signs a subscription code for a shop (on the vendor's server, which holds the private key). */
class IssueSubscription extends Command
{
    protected $signature = 'subscription:issue {shop : The shop\'s name}
        {--plan=basic : basic, pro or chain}
        {--months=1 : How many months from today}
        {--until= : Or the last day, Y-m-d}
        {--registers= : Open registers allowed at once (default: the plan\'s)}';

    protected $description = 'Sign a subscription code for a shop';

    public function handle(): int
    {
        $plans = config('subscription.plans');
        $plan = (string) $this->option('plan');
        if (! isset($plans[$plan])) {
            $this->error('Unknown plan. Plans: '.implode(', ', array_keys($plans)));

            return self::FAILURE;
        }
        if (! config('subscription.private_key')) {
            $this->error('Set SUBSCRIPTION_PRIVATE_KEY first (php artisan subscription:keys).');

            return self::FAILURE;
        }
        $until = $this->option('until') ?: now(config('pos.timezone'))->addMonthsNoOverflow((int) $this->option('months'))->toDateString();
        $registers = $this->option('registers') !== null ? (int) $this->option('registers') : $plans[$plan]['registers'];

        $code = SubscriptionCode::sign([
            'id' => (string) Str::ulid(), 'shop' => (string) $this->argument('shop'), 'plan' => $plan, 'until' => $until, 'registers' => $registers,
        ], config('subscription.private_key'));

        $this->line($code);

        return self::SUCCESS;
    }
}

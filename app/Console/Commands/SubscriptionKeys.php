<?php

namespace App\Console\Commands;

use App\Core\Subscription\SubscriptionCode;
use Illuminate\Console\Command;

/** Makes the vendor's key pair: the private key stays on the vendor's server, the public key goes to every shop. */
class SubscriptionKeys extends Command
{
    protected $signature = 'subscription:keys';

    protected $description = 'Make a new key pair for signing subscription codes';

    public function handle(): int
    {
        $pair = SubscriptionCode::keyPair();
        $this->line('Vendor server only (keep it secret):');
        $this->line('SUBSCRIPTION_PRIVATE_KEY='.$pair['private']);
        $this->newLine();
        $this->line('Every shop:');
        $this->line('SUBSCRIPTION_PUBLIC_KEY='.$pair['public']);

        return self::SUCCESS;
    }
}

<?php

namespace Modules\Messaging\Console;

use Illuminate\Console\Command;
use Modules\Customers\Contracts\CustomerStatements;
use Modules\Messaging\Services\Messenger;
use Modules\Messaging\Support\MessagingSettings;
use Modules\Messaging\Support\WhatsApp;

/** Once a day: customers who owe and were not reminded in the last 7 days get a WhatsApp reminder. */
class RemindDebts extends Command
{
    protected $signature = 'messaging:remind-debts {--force : Even when automatic reminders are off}';

    protected $description = 'Send reminders to customers who owe money (WhatsApp Cloud API or SMS)';

    public function handle(CustomerStatements $statements, Messenger $messenger): int
    {
        $settings = MessagingSettings::current();
        if (! $messenger->automatic() || (! $settings->autoRemind && ! $this->option('force'))) {
            $this->line('Automatic reminders are off.');

            return self::SUCCESS;
        }
        $debtors = array_filter($statements->debtors(), fn ($c) => WhatsApp::normalize($c->phone) !== null);
        $last = $messenger->lastReminders(array_map(fn ($c) => $c->id, $debtors));
        $sent = 0;
        foreach ($debtors as $debtor) {
            if (isset($last[$debtor->id]) && now()->diffInDays($last[$debtor->id], true) < 7) {
                continue;
            }
            if ($messenger->remindDebt($debtor)['ok']) {
                $sent++;
            }
        }
        $this->line("Reminded {$sent} customers.");

        return self::SUCCESS;
    }
}

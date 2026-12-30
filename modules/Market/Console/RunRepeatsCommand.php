<?php

namespace Modules\Market\Console;

use Illuminate\Console\Command;
use Modules\Market\Actions\RunRepeats;

class RunRepeatsCommand extends Command
{
    protected $signature = 'market:repeats';

    protected $description = 'Send the weekly orders of the delivery app whose time is near';

    public function handle(RunRepeats $run): int
    {
        $this->info('Sent: '.$run());

        return self::SUCCESS;
    }
}

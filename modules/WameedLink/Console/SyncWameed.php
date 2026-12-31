<?php

namespace Modules\WameedLink\Console;

use Illuminate\Console\Command;
use Modules\WameedLink\Services\WameedSync;

class SyncWameed extends Command
{
    protected $signature = 'wameed:sync';

    protected $description = 'Take the shop\'s new orders from Wameed, and send it their state and the menu';

    public function handle(WameedSync $sync): int
    {
        $result = $sync->run();
        $this->line($result['error'] ?? sprintf('%d new orders, menu %s', $result['orders'], $result['menu'] ? 'sent' : 'unchanged'));

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}

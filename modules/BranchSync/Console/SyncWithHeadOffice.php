<?php

namespace Modules\BranchSync\Console;

use Illuminate\Console\Command;
use Modules\BranchSync\Services\BranchSyncRunner;
use Modules\BranchSync\Support\HeadOfficeLink;

class SyncWithHeadOffice extends Command
{
    protected $signature = 'branch:sync';

    protected $description = 'Send this branch\'s orders and stock to head office and take its catalog';

    public function handle(BranchSyncRunner $runner): int
    {
        if (! HeadOfficeLink::current()->connected()) {
            $this->line('Not connected to a head office.');

            return self::SUCCESS;
        }
        $result = $runner->run();
        $this->line(sprintf('sent %d, pending %d, stock %d%s', $result['sent'], $result['pending'], $result['stock'],
            $result['catalog'] ? ', catalog '.json_encode($result['catalog']) : ''));
        if (! $result['ok']) {
            $this->error($result['error']);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

<?php

namespace Modules\Reports\Console;

use Illuminate\Console\Command;
use Modules\Orders\Contracts\OrderHistory;
use Modules\Reports\Services\SalesRecorder;

/** Fills the report tables again from every paid order (after an import, or a change of time zone). */
class RebuildReports extends Command
{
    protected $signature = 'reports:rebuild';

    protected $description = 'Rebuild the sales report tables from all paid orders';

    public function handle(OrderHistory $history, SalesRecorder $recorder): int
    {
        $recorder->truncate();
        $count = $history->each(fn ($order) => $recorder->record($order));
        $this->info("Recorded {$count} orders.");

        return self::SUCCESS;
    }
}

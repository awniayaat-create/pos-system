<?php

namespace Modules\Reports\Listeners;

use Modules\Orders\Events\OrderPaid;
use Modules\Reports\Services\SalesRecorder;

class RecordSale
{
    public function __construct(private SalesRecorder $recorder) {}

    public function handle(OrderPaid $event): void
    {
        $this->recorder->record($event->order);
    }
}

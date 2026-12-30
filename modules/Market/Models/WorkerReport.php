<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Model;

/** A customer says something is wrong with a job seeker's profile. */
class WorkerReport extends Model
{
    protected $table = 'market_worker_reports';

    protected $guarded = ['id'];
}

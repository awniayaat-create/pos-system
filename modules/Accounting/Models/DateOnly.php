<?php

namespace Modules\Accounting\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;

/** A `date` column kept as Y-m-d on every database (a date cast writes a time too, which breaks range queries on SQLite). */
trait DateOnly
{
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn ($v) => $v === null ? null : CarbonImmutable::parse($v)->startOfDay(),
            set: fn ($v) => $v === null ? null : CarbonImmutable::parse($v)->toDateString(),
        );
    }
}

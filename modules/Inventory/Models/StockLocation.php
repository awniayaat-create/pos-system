<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class StockLocation extends Model
{
    protected $fillable = ['warehouse_id', 'name', 'type'];

    public static function ofType(string $type): self
    {
        return self::where('type', $type)->orderBy('id')->firstOrFail();
    }

    /** The main shelf location; phase 3 maps each register to its own warehouse. */
    public static function main(): self
    {
        return self::ofType('internal');
    }

    public function isInternal(): bool
    {
        return $this->type === 'internal';
    }
}

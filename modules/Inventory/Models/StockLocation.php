<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class StockLocation extends Model
{
    protected $fillable = ['warehouse_id', 'name', 'type', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public static function ofType(string $type): self
    {
        return self::where('type', $type)->orderBy('id')->firstOrFail();
    }

    /** The main shelf location (the first internal one). */
    public static function main(): self
    {
        return self::ofType('internal');
    }

    /** The shelf a register sells from. */
    public static function forRegister(int $configId): self
    {
        $id = DB::table('stock_register_locations')->where('pos_config_id', $configId)->value('location_id');

        return ($id ? self::find($id) : null) ?? self::main();
    }

    public function scopeInternal($query)
    {
        return $query->where('type', 'internal');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function isInternal(): bool
    {
        return $this->type === 'internal';
    }
}

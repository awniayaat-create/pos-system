<?php

namespace Modules\Inventory\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A receipt from a supplier or a transfer between locations. */
class Picking extends Model
{
    public const RECEIPT = 'receipt';

    public const TRANSFER = 'transfer';

    protected $table = 'stock_pickings';

    protected $fillable = ['number', 'type', 'state', 'supplier_id', 'from_location_id', 'to_location_id', 'reference', 'note', 'user_id', 'validated_by', 'done_at'];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PickingLine::class, 'stock_picking_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'from_location_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'to_location_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isDraft(): bool
    {
        return $this->state === 'draft';
    }
}

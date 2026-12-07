<?php

namespace Modules\Pricelists\Actions;

use App\Core\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Modules\Pricelists\Models\OrderType;

/** Creates or updates an order type; only one is the default. */
class SaveOrderType
{
    public function __invoke(array $data, ?OrderType $type = null): OrderType
    {
        return DB::transaction(function () use ($data, $type) {
            $created = $type === null;
            $type ??= new OrderType;
            $type->fill($data)->save();
            if ($type->is_default) {
                OrderType::whereKeyNot($type->id)->update(['is_default' => false]);
            }
            Audit::log($created ? 'order_type.created' : 'order_type.updated', $type, $type->toPos());

            return $type;
        });
    }
}

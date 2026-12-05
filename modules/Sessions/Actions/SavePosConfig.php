<?php

namespace Modules\Sessions\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Sessions\Models\PosConfig;

class SavePosConfig
{
    /** @param  array{name: string, code: string, payment_method_ids?: list<int>}  $data */
    public function __invoke(PosConfig $config, array $data): PosConfig
    {
        return DB::transaction(function () use ($config, $data) {
            $config->fill(collect($data)->except('payment_method_ids')->all())->fill(['code' => strtoupper($data['code'])])->save();
            DB::table('pos_config_payment_method')->where('pos_config_id', $config->id)->delete();
            DB::table('pos_config_payment_method')->insert(array_map(
                fn ($id) => ['pos_config_id' => $config->id, 'payment_method_id' => $id],
                $data['payment_method_ids'] ?? [],
            ));

            return $config;
        });
    }
}

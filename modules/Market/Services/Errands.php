<?php

namespace Modules\Market\Services;

use App\Models\Setting;
use Modules\Market\Support\Geo;

/** What an errand costs: a base fee for the first kilometres, then a price for each started one. */
class Errands
{
    public function enabled(): bool
    {
        return (bool) Setting::get('market.errands', true);
    }

    /**
     * @param  array{lat?: ?float, lng?: ?float}  $pickup
     * @param  array{lat?: ?float, lng?: ?float}  $dropoff
     * @return array{fee: int, distance_km: ?float, problem: ?array{reason: string, message: string}}
     */
    public function quote(array $pickup, array $dropoff): array
    {
        $km = isset($pickup['lat'], $pickup['lng'], $dropoff['lat'], $dropoff['lng'])
            ? Geo::km((float) $pickup['lat'], (float) $pickup['lng'], (float) $dropoff['lat'], (float) $dropoff['lng']) : null;
        $base = (float) Setting::get('market.errand_base_km', 3);
        $fee = (int) Setting::get('market.errand_fee', 3000) + ($km !== null && $km > $base ? (int) ceil($km - $base) * (int) Setting::get('market.errand_per_km', 500) : 0);
        $max = (float) Setting::get('market.errand_max_km', 30);

        return [
            'fee' => $fee,
            'distance_km' => $km === null ? null : round($km, 1),
            'problem' => match (true) {
                ! $this->enabled() => ['reason' => 'closed', 'message' => __('Errands are switched off now.')],
                $km !== null && $max > 0 && $km > $max => ['reason' => 'too_far', 'message' => __('The two places are too far apart.')],
                default => null,
            },
        ];
    }
}

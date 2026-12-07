<?php

namespace Modules\StoreMap\Actions;

use App\Core\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\StoreMap\Models\Area;
use Modules\StoreMap\Models\Fixture;

/**
 * Saves an area's whole layout at once: its fixtures (moved, added, removed)
 * and, for each, the products on its levels and positions.
 */
class SaveAreaLayout
{
    /** @param  list<array>  $fixtures  validated rows */
    public function __invoke(Area $area, array $fixtures): void
    {
        foreach ($fixtures as $i => $row) {
            if ($area->cols < $row['x'] + $row['w'] || $area->rows < $row['y'] + $row['h']) {
                throw ValidationException::withMessages(["fixtures.$i.x" => __('The fixture goes past the edge of the area.')]);
            }
            $fixture = new Fixture($row);
            $bays = $fixture->bayCount();
            $seen = [];
            foreach ($row['slots'] ?? [] as $j => $slot) {
                if ($slot['level'] > $row['levels'] || $slot['position'] > $bays) {
                    throw ValidationException::withMessages(["fixtures.$i.slots.$j.level" => __('This place is not on the fixture.')]);
                }
                if (isset($seen[$slot['level'].'-'.$slot['position']])) {
                    throw ValidationException::withMessages(["fixtures.$i.slots.$j.position" => __('Two products in the same place.')]);
                }
                $seen[$slot['level'].'-'.$slot['position']] = true;
            }
        }

        DB::transaction(function () use ($area, $fixtures) {
            $keep = [];
            foreach ($fixtures as $row) {
                $fixture = ! empty($row['id']) ? $area->fixtures()->find($row['id']) : null;
                $fixture ??= new Fixture(['area_id' => $area->id]);
                $fixture->fill(collect($row)->only(['code', 'kind', 'x', 'y', 'w', 'h', 'rotation', 'levels', 'bays'])->all())->save();
                $keep[] = $fixture->id;

                $fixture->slots()->delete();
                foreach ($row['slots'] ?? [] as $slot) {
                    $fixture->slots()->create([
                        'product_id' => $slot['product_id'], 'level' => $slot['level'], 'position' => $slot['position'],
                        'min_quantity' => $slot['min_quantity'] ?? null,
                    ]);
                }
            }
            $area->fixtures()->whereNotIn('id', $keep)->delete();
            Audit::log('storemap.layout_saved', null, ['area' => $area->name, 'fixtures' => count($keep)]);
        });
    }
}

<?php

namespace Modules\Serials\Actions;

use App\Core\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Modules\Serials\Models\SerialNumber;

/** Adds units to stock by their serials (typed or scanned one per line). Serials already known are skipped. */
class ReceiveSerials
{
    /** @return array{added: int, skipped: list<string>} */
    public function __invoke(int $productId, array $serials, ?string $note, int $userId): array
    {
        $serials = array_values(array_unique(array_filter(array_map(fn ($s) => trim((string) $s), $serials), 'strlen')));

        return DB::transaction(function () use ($productId, $serials, $note, $userId) {
            $known = SerialNumber::where('product_id', $productId)->whereIn('serial', $serials)->pluck('serial')->all();
            $new = array_values(array_diff($serials, $known));
            foreach ($new as $serial) {
                SerialNumber::create(['product_id' => $productId, 'serial' => $serial, 'status' => 'in_stock', 'note' => $note]);
            }
            if ($new) {
                Audit::log('serials.received', null, ['product_id' => $productId, 'count' => count($new)], $userId);
            }

            return ['added' => count($new), 'skipped' => $known];
        });
    }
}

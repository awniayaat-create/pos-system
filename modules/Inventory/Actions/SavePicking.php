<?php

namespace Modules\Inventory\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Inventory\Models\Picking;
use Modules\Inventory\Models\StockLocation;

/** Creates or updates a draft receipt or transfer with its lines. */
class SavePicking
{
    /**
     * @param  array{type: string, supplier_id?: ?int, from_location_id?: ?int, to_location_id: int, reference?: ?string, note?: ?string, lines: list<array{product_id: int, quantity: string, unit_cost?: ?int, lot_code?: ?string, expires_on?: ?string}>}  $data
     */
    public function __invoke(?Picking $picking, array $data, User $user): Picking
    {
        if ($picking && ! $picking->isDraft()) {
            throw ValidationException::withMessages(['state' => __('Only drafts can be changed.')]);
        }
        $type = $picking?->type ?? $data['type'];
        $from = $type === Picking::RECEIPT ? StockLocation::ofType('supplier')->id : (int) $data['from_location_id'];
        if ($type === Picking::TRANSFER && $from === (int) $data['to_location_id']) {
            throw ValidationException::withMessages(['to_location_id' => __('Choose two different locations.')]);
        }

        return DB::transaction(function () use ($picking, $data, $user, $type, $from) {
            $picking ??= new Picking(['type' => $type, 'user_id' => $user->id, 'state' => 'draft', 'number' => $this->nextNumber($type)]);
            $picking->fill([
                'supplier_id' => $type === Picking::RECEIPT ? ($data['supplier_id'] ?? null) : null,
                'from_location_id' => $from,
                'to_location_id' => (int) $data['to_location_id'],
                'reference' => $data['reference'] ?? null,
                'note' => $data['note'] ?? null,
            ])->save();

            $picking->lines()->delete();
            foreach ($data['lines'] as $line) {
                $picking->lines()->create([
                    'product_id' => $line['product_id'],
                    'quantity' => $line['quantity'],
                    'unit_cost' => (int) ($line['unit_cost'] ?? 0),
                    'lot_code' => $type === Picking::RECEIPT ? ($line['lot_code'] ?? null) : null,
                    'expires_on' => $type === Picking::RECEIPT ? ($line['expires_on'] ?? null) : null,
                ]);
            }

            return $picking;
        });
    }

    private function nextNumber(string $type): string
    {
        $prefix = $type === Picking::RECEIPT ? 'R' : 'T';
        $last = Picking::where('type', $type)->lockForUpdate()->count();

        return sprintf('%s/%05d', $prefix, $last + 1);
    }
}

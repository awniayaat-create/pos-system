<?php

namespace Modules\Invoices\Actions;

use App\Core\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Invoices\Models\SalesDocument;

/** Writes a quotation or invoice draft and works out its lines: qty × price, − discount %, + tax %. */
class SaveDocument
{
    public function __invoke(?SalesDocument $doc, string $kind, array $data, int $userId): SalesDocument
    {
        if ($doc && ! $doc->editable()) {
            throw ValidationException::withMessages(['status' => __('Only drafts can be changed.')]);
        }

        return DB::transaction(function () use ($doc, $kind, $data, $userId) {
            $lines = [];
            foreach (array_values($data['lines']) as $i => $l) {
                $price = Money::fromMajor((string) $l['unit_price']);
                $gross = Money::divRound(Money::fromMajor((string) $l['quantity'], 3) * $price, 1000);
                $discount = Money::percent($gross, (string) ($l['discount_percent'] ?? '0'));
                $subtotal = $gross - $discount;
                $tax = Money::percent($subtotal, (string) ($l['tax_percent'] ?? '0'));
                $lines[] = [
                    'product_id' => $l['product_id'] ?? null, 'description' => $l['description'], 'quantity' => $l['quantity'], 'unit_price' => $price,
                    'discount_percent' => $l['discount_percent'] ?? 0, 'tax_percent' => $l['tax_percent'] ?? 0,
                    'subtotal' => $subtotal, 'tax' => $tax, 'total' => $subtotal + $tax, 'sort' => $i, 'discount' => $discount,
                ];
            }
            $values = [
                'customer_id' => $data['customer_id'], 'issue_date' => $data['issue_date'], 'due_date' => $data['due_date'] ?? null, 'notes' => $data['notes'] ?? null,
                'subtotal' => array_sum(array_column($lines, 'subtotal')), 'discount' => array_sum(array_column($lines, 'discount')),
                'tax' => array_sum(array_column($lines, 'tax')), 'total' => array_sum(array_column($lines, 'total')),
            ];
            $doc ??= new SalesDocument(['kind' => $kind, 'status' => 'draft', 'user_id' => $userId]);
            $doc->fill($values)->save();
            $doc->lines()->delete();
            foreach ($lines as $line) {
                unset($line['discount']);
                $doc->lines()->create($line);
            }

            return $doc->load('lines');
        });
    }

    public static function nextNumber(string $kind): string
    {
        $prefix = $kind === 'quote' ? 'QUO-' : 'INV-';
        $last = SalesDocument::where('number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('number')->value('number');

        return $prefix.str_pad((string) ((int) substr((string) $last, 4) + 1), 6, '0', STR_PAD_LEFT);
    }
}

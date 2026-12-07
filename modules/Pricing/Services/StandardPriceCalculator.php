<?php

namespace Modules\Pricing\Services;

use App\Core\Money\Money;
use Modules\Pricing\Contracts\PriceCalculator;
use Modules\Pricing\Data\PricedOrder;

/**
 * The one pricing algorithm. Its JavaScript twin is
 * modules/Pricing/resources/js/pricing.js, and both are checked against
 * modules/Pricing/Tests/pricing-cases.json, so the cashier screen and the
 * server always agree to the last fils.
 *
 * Per line:
 *   1. gross    = round(unit price × quantity)
 *   2. discount = round(gross × line discount %) + fixed discount amount (same sign as gross),
 *               never more than the gross
 *   3. after    = gross − discount
 *   4. order discount: round(sum(after) × order %) spread over lines by "after" (largest remainder)
 *   5. net      = after − share of the order discount (tax included when taxes are included)
 *   6. included percent taxes: base = round(net × 10000 / (10000 + sum of rates in basis points)),
 *      each tax = round(base × rate), the last included tax takes the remainder so base + taxes = net
 *   7. excluded taxes on the base: percent → round(base × rate); fixed → round(amount × quantity)
 *   8. total    = base + all taxes
 * Order: totals are sums; a service charge (dine-in "خدمة") is a percent of the
 * lines' totals, untaxed; cash rounding adjusts the grand total (rounding line).
 */
class StandardPriceCalculator implements PriceCalculator
{
    public function price(array $lines, string $orderDiscountPercent = '0', int $cashRounding = 0, string $roundingMode = 'nearest', string $servicePercent = '0'): PricedOrder
    {
        $rows = [];
        foreach ($lines as $line) {
            $qtyMilli = Money::fromMajor($line->quantity, 3);
            $gross = Money::divRound($line->unitPrice * $qtyMilli, 1000);
            $discount = Money::percent($gross, $line->discountPercent);
            if ($line->discountAmount !== 0) {
                $sign = $gross < 0 ? -1 : 1;
                $discount = $sign * min(abs($gross), abs($discount) + abs($line->discountAmount));
            }
            $rows[] = ['line' => $line, 'qtyMilli' => $qtyMilli, 'gross' => $gross, 'discount' => $discount, 'after' => $gross - $discount];
        }

        $afterTotal = array_sum(array_column($rows, 'after'));
        $orderDiscount = Money::percent($afterTotal, $orderDiscountPercent);
        $shares = Money::allocate($orderDiscount, array_map(fn ($r) => abs($r['after']), $rows));

        $priced = [];
        foreach ($rows as $i => $row) {
            $net = $row['after'] - $shares[$i];
            $priced[] = $this->taxLine($net, $row['qtyMilli'], $row['line']->taxes) + [
                'gross' => $row['gross'],
                'discount' => $row['discount'] + $shares[$i],
            ];
        }

        $priced = array_map(fn ($l) => [
            'gross' => $l['gross'], 'discount' => $l['discount'], 'subtotal' => $l['subtotal'],
            'tax' => $l['tax'], 'total' => $l['total'], 'taxes' => $l['taxes'],
        ], $priced);

        $linesTotal = array_sum(array_column($priced, 'total'));
        $service = Money::percent($linesTotal, $servicePercent);
        $total = $linesTotal + $service;
        $rounded = Money::roundTo($total, $cashRounding, $roundingMode);

        return new PricedOrder(
            lines: $priced,
            subtotal: array_sum(array_column($priced, 'subtotal')),
            tax: array_sum(array_column($priced, 'tax')),
            discount: array_sum(array_column($priced, 'discount')),
            service: $service,
            rounding: $rounded - $total,
            total: $rounded,
        );
    }

    /**
     * @param  list<array{id?: int, type: string, amount: string, price_include: bool}>  $taxes
     * @return array{subtotal: int, tax: int, total: int, taxes: list<array{id: int|null, amount: int, base: int}>}
     */
    private function taxLine(int $net, int $qtyMilli, array $taxes): array
    {
        $included = array_values(array_filter($taxes, fn ($t) => $t['type'] === 'percent' && $t['price_include']));
        $excluded = array_values(array_filter($taxes, fn ($t) => ! ($t['type'] === 'percent' && $t['price_include'])));

        $includedBp = array_sum(array_map(fn ($t) => Money::fromMajor($t['amount'], 2), $included));
        $base = $includedBp > 0 ? Money::divRound($net * 10000, 10000 + $includedBp) : $net;

        $taxRows = [];
        $remaining = $net - $base;
        foreach ($included as $i => $tax) {
            $amount = $i === count($included) - 1 ? $remaining : Money::percent($base, $tax['amount']);
            $remaining -= $amount;
            $taxRows[] = ['id' => $tax['id'] ?? null, 'amount' => $amount, 'base' => $base];
        }
        foreach ($excluded as $tax) {
            $amount = $tax['type'] === 'percent'
                ? Money::percent($base, $tax['amount'])
                : Money::divRound(Money::fromMajor($tax['amount'], 0) * $qtyMilli, 1000);
            $taxRows[] = ['id' => $tax['id'] ?? null, 'amount' => $amount, 'base' => $base];
        }

        $tax = array_sum(array_column($taxRows, 'amount'));

        return ['subtotal' => $base, 'tax' => $tax, 'total' => $base + $tax, 'taxes' => $taxRows];
    }
}

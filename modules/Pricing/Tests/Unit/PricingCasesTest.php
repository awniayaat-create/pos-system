<?php

namespace Modules\Pricing\Tests\Unit;

use Modules\Pricing\Data\PriceLine;
use Modules\Pricing\Services\StandardPriceCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The same cases run in modules/Pricing/Tests/js/pricing.test.js. */
class PricingCasesTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_case(array $case): void
    {
        $lines = array_map(fn ($l) => PriceLine::fromArray($l), $case['lines']);
        $result = (new StandardPriceCalculator)->price($lines, $case['order_discount_percent'] ?? '0', $case['cash_rounding'] ?? 0, $case['rounding_mode'] ?? 'nearest', $case['service_percent'] ?? '0');

        $this->assertSame($case['expected'], $result->toArray(), $case['name']);
        $this->assertSame($result->total - $result->rounding, $result->subtotal + $result->tax + $result->service, 'subtotal + tax + service = total before rounding');
    }

    public static function cases(): array
    {
        $cases = json_decode(file_get_contents(__DIR__.'/../pricing-cases.json'), true);

        return array_combine(array_column($cases, 'name'), array_map(fn ($c) => [$c], $cases));
    }
}

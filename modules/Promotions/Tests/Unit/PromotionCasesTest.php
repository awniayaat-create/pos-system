<?php

namespace Modules\Promotions\Tests\Unit;

use Carbon\CarbonImmutable;
use Modules\Promotions\Support\PromotionEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The same cases run in modules/Promotions/Tests/js/promotions.test.js. */
class PromotionCasesTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_case(array $case, array $promotions): void
    {
        $this->assertSame($case['expected'], PromotionEngine::bestFor($promotions, $case['product'], $case['quantity'], $case['unit_price'], $case['local']), $case['name']);
    }

    public static function cases(): array
    {
        $data = json_decode(file_get_contents(__DIR__.'/../promotion-cases.json'), true);

        return array_combine(array_column($data['cases'], 'name'), array_map(fn ($c) => [$c, $data['promotions']], $data['cases']));
    }

    public function test_local_time_uses_the_shop_time_zone(): void
    {
        $this->assertSame(['date' => '2026-12-03', 'weekday' => 4, 'minutes' => 1050], PromotionEngine::localTime(CarbonImmutable::parse('2026-12-03T14:30:00Z'), 'Asia/Baghdad'));
        $this->assertSame(['date' => '2026-12-04', 'weekday' => 5, 'minutes' => 90], PromotionEngine::localTime(CarbonImmutable::parse('2026-12-03T22:30:00Z'), 'Asia/Baghdad'));
    }
}

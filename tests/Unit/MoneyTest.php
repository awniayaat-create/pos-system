<?php

namespace Tests\Unit;

use App\Core\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    public function test_from_and_to_major_units(): void
    {
        $this->assertSame(1250, Money::fromMajor('12.50', 2));
        $this->assertSame(1250, Money::fromMajor('12.495', 2));
        $this->assertSame(-1250, Money::fromMajor('-12.5', 2));
        $this->assertSame(1250, Money::fromMajor('1250', 0));
        $this->assertSame(13, Money::fromMajor('12.5', 0));
        $this->assertSame('12.50', Money::toMajor(1250, 2));
        $this->assertSame('-0.05', Money::toMajor(-5, 2));
        $this->assertSame('1250', Money::toMajor(1250, 0));
    }

    public function test_rejects_text_that_is_not_an_amount(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Money::fromMajor('12,5');
    }

    #[DataProvider('divisions')]
    public function test_div_round_rounds_half_away_from_zero(int $n, int $d, int $expected): void
    {
        $this->assertSame($expected, Money::divRound($n, $d));
    }

    public static function divisions(): array
    {
        return [[5, 2, 3], [-5, 2, -3], [4, 3, 1], [5, 3, 2], [-7, 2, -4], [7, -2, -4], [0, 5, 0]];
    }

    public function test_percent_and_cash_rounding(): void
    {
        $this->assertSame(1500, Money::percent(10000, 15));
        $this->assertSame(750, Money::percent(10000, '7.5'));
        $this->assertSame(1, Money::percent(10, '7.5')); // 0.75 → 1
        $this->assertSame(1250, Money::roundTo(1130, 250));
        $this->assertSame(1000, Money::roundTo(1120, 250));
        $this->assertSame(1137, Money::roundTo(1137, 0));
    }

    public function test_allocate_parts_always_add_up(): void
    {
        $this->assertSame([34, 33, 33], Money::allocate(100, [1, 1, 1]));
        $this->assertSame([500, 250, 250], Money::allocate(1000, [2, 1, 1]));
        $this->assertSame([0, 0], Money::allocate(10, [0, 0]));

        foreach ([[1001, [3, 7, 11]], [-999, [5, 5, 1]], [7, [1, 2, 3, 4]]] as [$amount, $weights]) {
            $this->assertSame($amount, array_sum(Money::allocate($amount, $weights)));
        }
    }

    public function test_convert_matches_the_js_twin(): void
    {
        $this->assertSame(26200, Money::convert(2000, 2, '1310', 0));
        $this->assertSame(13, Money::convert(1, 2, '1310.5', 0));
        $this->assertSame(-6550, Money::convert(-500, 2, '1310', 0));
        $this->assertSame(1310000000, Money::convert(100000000, 2, '1310', 0));
    }
}

<?php

namespace Modules\Pricelists\Tests\Unit;

use Modules\Pricelists\Support\PricelistEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The same cases run in modules/Pricelists/Tests/js/pricelists.test.js. */
class PricelistCasesTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_case(array $case, array $items): void
    {
        $this->assertSame($case['expected'], PricelistEngine::priceFor($items, $case['product'], $case['quantity']), $case['name']);
    }

    public static function cases(): array
    {
        $data = json_decode(file_get_contents(__DIR__.'/../pricelist-cases.json'), true);
        $cases = array_map(fn ($c) => [$c, $data['items']], $data['cases']);
        $cases[] = [$data['empty'], $data['empty']['items']];

        return array_combine(array_map(fn ($c) => $c[0]['name'], $cases), $cases);
    }
}

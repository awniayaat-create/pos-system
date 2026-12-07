<?php

namespace Tests\Unit;

use App\Core\Zatca\ZatcaQr;
use PHPUnit\Framework\TestCase;

class ZatcaQrTest extends TestCase
{
    public function test_it_matches_the_zatca_sample_and_counts_utf8_bytes(): void
    {
        $this->assertSame(
            'AQxCb2JzIFJlY29yZHMCDzMxMDEyMjM5MzUwMDAwMwMUMjAyMi0wNC0yNVQxNTozMDowMFoEBzEwMDAuMDAFBjE1MC4wMA==',
            ZatcaQr::encode('Bobs Records', '310122393500003', '2022-04-25T15:30:00Z', 100000, 15000),
        );
        $raw = base64_decode(ZatcaQr::encode('مطعم', '300000000000003', '2026-12-07T10:00:00Z', 11500, 1500));
        $this->assertSame([1, 8], [ord($raw[0]), ord($raw[1])]);
        $this->assertStringEndsWith(chr(5).chr(5).'15.00', $raw);
    }
}

<?php

namespace App\Core\Zatca;

use App\Core\Money\Money;
use DateTimeInterface;

/**
 * The QR code of a Saudi simplified tax invoice (ZATCA / FATOORA phase 1): base64 of five TLV fields —
 * 1 seller name, 2 VAT number, 3 time (ISO 8601), 4 total with VAT, 5 VAT amount. Lengths are UTF-8 bytes.
 * The JS twin is resources/js/zatca.js.
 */
final class ZatcaQr
{
    public static function encode(string $seller, string $vatNumber, DateTimeInterface|string $at, int $total, int $vat, int $decimals = 2): string
    {
        $time = $at instanceof DateTimeInterface ? $at->format('Y-m-d\TH:i:s\Z') : $at;
        $fields = [$seller, $vatNumber, $time, self::amount($total, $decimals), self::amount($vat, $decimals)];
        $bytes = '';
        foreach ($fields as $i => $value) {
            $value = mb_strcut($value, 0, 255, 'UTF-8');
            $bytes .= chr($i + 1).chr(strlen($value)).$value;
        }

        return base64_encode($bytes);
    }

    private static function amount(int $minor, int $decimals): string
    {
        return number_format((float) Money::toMajor($minor, $decimals), 2, '.', '');
    }
}

<?php

namespace Modules\Catalog\Support;

/**
 * Scale (in-store) EAN-13 barcodes: PP CCCCC VVVVV K
 *   PP    prefix (20–29 by default)
 *   CCCCC product code (the product's barcode is stored as PP + CCCCC)
 *   VVVVV weight in grams, or price in minor units
 *   K     check digit
 * The JS twin is modules/Catalog/resources/js/scaleBarcode.js.
 */
final class ScaleBarcode
{
    /**
     * @param  list<string>  $prefixes
     * @return array{code: string, value: int}|null
     */
    public static function parse(string $barcode, array $prefixes): ?array
    {
        if (! preg_match('/^\d{13}$/', $barcode) || ! in_array(substr($barcode, 0, 2), $prefixes, true)) {
            return null;
        }
        if (! self::validCheckDigit($barcode)) {
            return null;
        }

        return ['code' => substr($barcode, 0, 7), 'value' => (int) substr($barcode, 7, 5)];
    }

    public static function validCheckDigit(string $ean13): bool
    {
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $ean13[$i] * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10 === (int) $ean13[12];
    }
}

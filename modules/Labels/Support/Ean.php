<?php

namespace Modules\Labels\Support;

/** EAN-13 for products that have no barcode: an in-store number, prefix + product id + check digit. */
final class Ean
{
    public static function checkDigit(string $twelve): int
    {
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $twelve[$i] * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10;
    }

    /** "299" + the id padded to 9 digits + check digit. A retry number moves to the next free code. */
    public static function internal(string $prefix, int $productId, int $retry = 0): string
    {
        $prefix = substr(preg_replace('/\D/', '', $prefix) ?: '299', 0, 6);
        $body = $prefix.str_pad((string) ($productId + $retry * 1_000_000), 12 - strlen($prefix), '0', STR_PAD_LEFT);
        $body = substr($body, 0, 12);

        return $body.self::checkDigit($body);
    }
}

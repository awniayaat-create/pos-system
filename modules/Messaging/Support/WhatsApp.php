<?php

namespace Modules\Messaging\Support;

/** Phone numbers and click-to-chat links. Public so other modules (installments) can build reminders. */
final class WhatsApp
{
    /**
     * An Iraqi number as WhatsApp wants it: digits with the country code (9647…).
     * "0770 123 4567", "+964 770…", "00964770…" and "770…" all give 9647701234567.
     */
    public static function normalize(?string $phone, string $country = '964'): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, $country)) {
            return strlen($digits) >= strlen($country) + 8 ? $digits : null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return strlen($digits) >= 8 ? $country.$digits : null;
    }

    /** A wa.me link that opens WhatsApp (app or web) with the text ready to send. */
    public static function link(?string $phone, string $text): ?string
    {
        $to = self::normalize($phone);

        return $to ? 'https://wa.me/'.$to.'?text='.rawurlencode($text) : null;
    }

    /** ":name owes :balance" → filled in. */
    public static function fill(string $template, array $values): string
    {
        return strtr($template, collect($values)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => (string) $v])->all());
    }
}

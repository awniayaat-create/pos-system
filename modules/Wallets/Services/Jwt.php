<?php

namespace Modules\Wallets\Services;

/** The few lines of HS256 JWT the wallet gateways need. */
final class Jwt
{
    public static function encode(array $payload, string $secret): string
    {
        $parts = [self::b64(json_encode(['typ' => 'JWT', 'alg' => 'HS256'])), self::b64(json_encode($payload))];
        $parts[] = self::b64(hash_hmac('sha256', implode('.', $parts), $secret, true));

        return implode('.', $parts);
    }

    /** @return ?array the payload, or null when the signature or the expiry is wrong */
    public static function decode(string $token, string $secret): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        $header = json_decode(self::unb64($parts[0]), true);
        if (($header['alg'] ?? null) !== 'HS256') {
            return null;
        }
        $expected = self::b64(hash_hmac('sha256', $parts[0].'.'.$parts[1], $secret, true));
        if (! hash_equals($expected, $parts[2])) {
            return null;
        }
        $payload = json_decode(self::unb64($parts[1]), true);
        if (! is_array($payload) || (isset($payload['exp']) && $payload['exp'] < time())) {
            return null;
        }

        return $payload;
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'));
    }
}

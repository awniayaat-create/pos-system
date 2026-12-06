<?php

namespace App\Core\Subscription;

use Illuminate\Support\Str;

/**
 * A subscription code: "NQ1." + base64url(JSON payload) + "." + base64url(Ed25519 signature).
 * Payload: id, shop, plan, until (Y-m-d, last day included), registers (null = any), issued.
 * The vendor signs with the private key; every shop checks with the public key.
 */
final class SubscriptionCode
{
    public const PREFIX = 'NQ1';

    /** @param array{id: string, shop: string, plan: string, until: string, registers: ?int, issued?: string} $payload */
    public static function sign(array $payload, string $privateKeyB64): string
    {
        $key = base64_decode($privateKeyB64, true);
        if (! $key || strlen($key) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new \InvalidArgumentException('SUBSCRIPTION_PRIVATE_KEY is not an Ed25519 secret key.');
        }
        $payload += ['issued' => now()->toDateString()];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);

        return self::PREFIX.'.'.self::b64($json).'.'.self::b64(sodium_crypto_sign_detached($json, $key));
    }

    /** The payload when the code is genuine, else null. */
    /**
     * A new code for a shop with the vendor's private key (config subscription.private_key).
     *
     * @param  ?int  $registers  null = the plan's limit
     */
    public static function issue(string $shop, string $plan, string $until, ?int $registers = null): string
    {
        $plans = config('subscription.plans');
        if (! isset($plans[$plan])) {
            throw new \InvalidArgumentException("Unknown plan $plan");
        }
        $key = config('subscription.private_key') ?: throw new \RuntimeException('SUBSCRIPTION_PRIVATE_KEY is not set');

        return self::sign([
            'id' => (string) Str::ulid(), 'shop' => $shop, 'plan' => $plan, 'until' => $until,
            'registers' => $registers ?? $plans[$plan]['registers'],
        ], $key);
    }

    public static function verify(?string $code, ?string $publicKeyB64): ?array
    {
        $parts = explode('.', trim((string) $code));
        $key = base64_decode((string) $publicKeyB64, true);
        if (count($parts) !== 3 || $parts[0] !== self::PREFIX || ! $key || strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return null;
        }
        $json = self::unb64($parts[1]);
        $signature = self::unb64($parts[2]);
        if (strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return null;
        }
        try {
            if (! sodium_crypto_sign_verify_detached($signature, $json, $key)) {
                return null;
            }
        } catch (\SodiumException) {
            return null;
        }
        $data = json_decode($json, true);

        return is_array($data) && isset($data['until'], $data['shop']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $data['until']) ? $data : null;
    }

    /** @return array{public: string, private: string} a new vendor key pair, base64 */
    public static function keyPair(): array
    {
        $pair = sodium_crypto_sign_keypair();

        return ['public' => base64_encode(sodium_crypto_sign_publickey($pair)), 'private' => base64_encode(sodium_crypto_sign_secretkey($pair))];
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'), true);
    }
}

<?php

namespace Modules\Messaging\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Text messages (SMS) for customers without WhatsApp. Mode: off, fallback (when a WhatsApp
 * Cloud message fails) or always (receipts sent from the server and reminders go by SMS).
 * Driver: "http" for any Iraqi SMS company with a web API (URL and body with {to} and {message}),
 * or "twilio".
 */
final class SmsSettings
{
    public const MODES = ['off', 'fallback', 'always'];

    public const DRIVERS = ['http', 'twilio'];

    public function __construct(
        public readonly string $mode,
        public readonly string $driver,
        public readonly ?string $url,
        public readonly string $method,
        public readonly ?string $body,
        public readonly ?string $authHeader,
        public readonly ?string $secret,
        public readonly ?string $account,
        public readonly ?string $from,
    ) {}

    public static function current(): self
    {
        $mode = (string) Setting::get('messaging.sms_mode', 'off');
        $driver = (string) Setting::get('messaging.sms_driver', 'http');

        return new self(
            in_array($mode, self::MODES, true) ? $mode : 'off',
            in_array($driver, self::DRIVERS, true) ? $driver : 'http',
            Setting::get('messaging.sms_url') ?: null,
            Setting::get('messaging.sms_method') === 'GET' ? 'GET' : 'POST',
            Setting::get('messaging.sms_body') ?: null,
            Setting::get('messaging.sms_auth_header') ?: null,
            self::decrypt(Setting::get('messaging.sms_secret')),
            Setting::get('messaging.sms_account') ?: null,
            Setting::get('messaging.sms_from') ?: null,
        );
    }

    public function configured(): bool
    {
        return $this->mode !== 'off' && match ($this->driver) {
            'twilio' => $this->account && $this->secret && $this->from,
            default => (bool) $this->url,
        };
    }

    public function always(): bool
    {
        return $this->mode === 'always' && $this->configured();
    }

    public function fallback(): bool
    {
        return $this->mode === 'fallback' && $this->configured();
    }

    public static function save(array $data): void
    {
        foreach (['sms_mode', 'sms_driver', 'sms_url', 'sms_method', 'sms_body', 'sms_auth_header', 'sms_account', 'sms_from'] as $key) {
            if (array_key_exists($key, $data)) {
                Setting::put('messaging.'.$key, $data[$key]);
            }
        }
        if (! empty($data['sms_secret'])) {
            Setting::put('messaging.sms_secret', Crypt::encryptString($data['sms_secret']));
        }
    }

    private static function decrypt(?string $value): ?string
    {
        try {
            return $value ? Crypt::decryptString($value) : null;
        } catch (DecryptException) {
            return null;
        }
    }
}

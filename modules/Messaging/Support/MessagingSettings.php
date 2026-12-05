<?php

namespace Modules\Messaging\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * How messages go out. "link" (default) opens WhatsApp on the device with the text ready;
 * "cloud" sends from the shop's WhatsApp Business number through Meta's Cloud API.
 */
final class MessagingSettings
{
    public const RECEIPT_TEXT = "شكراً لتسوقكم من {shop} 🌟\nوصلكم رقم {number} بمبلغ {total}:\n{link}";

    public const DEBT_TEXT = "مرحباً {name}،\nالرصيد المستحق عليكم لدى {shop} هو {balance}.\nكشف الحساب: {link}\nشكراً لتعاملكم معنا.";

    public function __construct(
        public readonly string $driver,
        public readonly ?string $token,
        public readonly ?string $phoneId,
        public readonly ?string $debtTemplate,
        public readonly string $receiptText,
        public readonly string $debtText,
        public readonly bool $autoRemind,
    ) {}

    public static function current(): self
    {
        $token = Setting::get('messaging.cloud_token');
        try {
            $token = $token ? Crypt::decryptString($token) : null;
        } catch (DecryptException) {
            $token = null;
        }

        return new self(
            Setting::get('messaging.driver', 'link') === 'cloud' ? 'cloud' : 'link',
            $token,
            Setting::get('messaging.cloud_phone_id') ?: null,
            Setting::get('messaging.debt_template') ?: null,
            Setting::get('messaging.receipt_text') ?: self::RECEIPT_TEXT,
            Setting::get('messaging.debt_text') ?: self::DEBT_TEXT,
            (bool) Setting::get('messaging.auto_remind', false),
        );
    }

    public function cloud(): bool
    {
        return $this->driver === 'cloud' && $this->token && $this->phoneId;
    }

    public static function save(array $data): void
    {
        foreach (['driver', 'cloud_phone_id', 'debt_template', 'receipt_text', 'debt_text', 'auto_remind'] as $key) {
            if (array_key_exists($key, $data)) {
                Setting::put('messaging.'.$key, $data[$key]);
            }
        }
        if (! empty($data['cloud_token'])) {
            Setting::put('messaging.cloud_token', Crypt::encryptString($data['cloud_token']));
        }
    }
}

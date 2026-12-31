<?php

namespace Modules\WameedLink\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/** Where Wameed is and this shop's key there; what of the menu goes; and how the last exchange went. */
final class Link
{
    /** The order channel that app orders come in on. */
    public const CHANNEL = 'wameed';

    private function __construct(public readonly string $url, public readonly string $token) {}

    public static function current(): ?self
    {
        $saved = Setting::get('wameed_link.key');
        try {
            $data = $saved ? json_decode(Crypt::decryptString($saved), true) : null;
        } catch (DecryptException) {
            $data = null;
        }

        return isset($data['url'], $data['token']) ? new self($data['url'], $data['token']) : null;
    }

    /** The code from Wameed's management ("WMD1.…"), or null when it is not one. */
    public static function read(string $code): ?self
    {
        $code = preg_replace('/\s+/', '', $code);
        $data = str_starts_with($code, 'WMD1.') ? json_decode((string) base64_decode(strtr(substr($code, 5), '-_', '+/'), true), true) : null;
        if (! is_array($data) || ! is_string($data['url'] ?? null) || ! is_string($data['token'] ?? null)
            || ! preg_match('#^https?://[^/\s@]+$#', $data['url']) || ! preg_match('/^\d+\.[A-Za-z0-9]+$/', $data['token'])) {
            return null;
        }

        return new self($data['url'], $data['token']);
    }

    public function save(): void
    {
        Setting::put('wameed_link.key', Crypt::encryptString((string) json_encode(['url' => $this->url, 'token' => $this->token])));
        Setting::forget('wameed_link.state');
    }

    public static function forget(): void
    {
        Setting::forget('wameed_link.key');
        Setting::forget('wameed_link.state');
    }

    /** @return array{categories: ?list<int>, stock: bool, picked: bool} nothing of the menu goes before the shop has picked */
    public static function options(): array
    {
        return (array) Setting::get('wameed_link.options', []) + ['categories' => null, 'stock' => false, 'picked' => false];
    }

    public static function saveOptions(?array $categories, bool $stock): void
    {
        Setting::put('wameed_link.options', ['categories' => $categories, 'stock' => $stock, 'picked' => true]);
    }

    /** @return array<string, mixed> */
    public static function state(): array
    {
        return (array) Setting::get('wameed_link.state', []) + [
            'hello' => null, 'hello_at' => null, 'orders_at' => null, 'menu_at' => null, 'menu_hash' => null, 'menu_version' => null,
            'menu_retry_at' => null, 'photos' => [], 'left_out' => [], 'sent' => 0, 'paused_until' => null, 'retry_at' => null, 'error' => null,
        ];
    }

    public static function remember(array $changes): void
    {
        $state = array_merge(self::state(), $changes);
        if ($state != self::state()) {
            Setting::put('wameed_link.state', $state);
        }
    }
}

<?php

namespace Modules\BranchSync\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/** This server as a branch: where head office is, its token, and how the last sync went. */
final class HeadOfficeLink
{
    public function __construct(
        public readonly ?string $url,
        public readonly ?string $token,
        public readonly bool $pullPrices,
    ) {}

    public static function current(): self
    {
        $token = Setting::get('branch_sync.token');
        try {
            $token = $token ? Crypt::decryptString($token) : null;
        } catch (DecryptException) {
            $token = null;
        }

        return new self(Setting::get('branch_sync.url') ?: null, $token, (bool) Setting::get('branch_sync.pull_prices', true));
    }

    public static function save(?string $url, ?string $token, bool $pullPrices): void
    {
        Setting::put('branch_sync.url', $url ? rtrim($url, '/') : null);
        if ($token !== null) {
            Setting::put('branch_sync.token', $token === '' ? null : Crypt::encryptString($token));
        }
        Setting::put('branch_sync.pull_prices', $pullPrices);
    }

    public function connected(): bool
    {
        return $this->url !== null && $this->token !== null;
    }

    /** @return array{last_push_at: ?string, last_pull_at: ?string, catalog_version: int, error: ?string} */
    public static function state(): array
    {
        return (array) Setting::get('branch_sync.state', []) + ['last_push_at' => null, 'last_pull_at' => null, 'catalog_version' => 0, 'error' => null];
    }

    public static function remember(array $changes): void
    {
        Setting::put('branch_sync.state', array_merge(self::state(), $changes));
    }
}

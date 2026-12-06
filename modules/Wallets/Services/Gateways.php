<?php

namespace Modules\Wallets\Services;

use Modules\Wallets\Services\Gateways\QiCard;
use Modules\Wallets\Services\Gateways\WalletGateway;
use Modules\Wallets\Services\Gateways\ZainCashLegacy;
use Modules\Wallets\Services\Gateways\ZainCashV2;

/** The gateways by wallet key (payment_methods.wallet). ZainCash uses v2 when its client id is set. */
class Gateways
{
    public const PROVIDERS = ['zaincash', 'qicard'];

    public function get(string $provider): ?WalletGateway
    {
        return match ($provider) {
            'zaincash' => app(ZainCashV2::class)->configured() ? app(ZainCashV2::class) : app(ZainCashLegacy::class),
            'qicard' => app(QiCard::class),
            default => null,
        };
    }

    /** @return array<string, bool> which gateways the till may ask */
    public function available(): array
    {
        return collect(self::PROVIDERS)->mapWithKeys(fn ($p) => [$p => (bool) $this->get($p)?->configured()])->all();
    }
}

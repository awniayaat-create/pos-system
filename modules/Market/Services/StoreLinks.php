<?php

namespace Modules\Market\Services;

use App\Core\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Market\Models\LinkItem;
use Modules\Market\Models\Store;
use Modules\Market\Models\StoreLink;

/**
 * The key a store's own Nuqta calls with. It is handed over as one code to paste, which also says where to call;
 * only a hash of the secret stays here, so the code is shown once.
 */
class StoreLinks
{
    public const PREFIX = 'WMD1.';

    /** A new code; the one before stops working. */
    public function issue(Store $store, int $userId): string
    {
        $secret = Str::random(40);
        $link = StoreLink::updateOrCreate(['store_id' => $store->id], ['token_hash' => hash('sha256', $secret), 'user_id' => $userId]);
        Audit::log('market_link.issued', $link, ['store' => $store->name], $userId);

        return self::PREFIX.rtrim(strtr(base64_encode((string) json_encode(['url' => url('/'), 'token' => $store->id.'.'.$secret])), '+/', '-_'), '=');
    }

    /** The store keeps its items; from now on they are changed by hand again. */
    public function remove(Store $store, int $userId): void
    {
        DB::transaction(function () use ($store, $userId) {
            LinkItem::where('store_id', $store->id)->delete();
            StoreLink::where('store_id', $store->id)->delete();
            Audit::log('market_link.removed', $store, ['store' => $store->name], $userId);
        });
    }

    public function resolve(?string $token): ?StoreLink
    {
        [$id, $secret] = explode('.', (string) $token, 2) + [1 => ''];
        $link = ctype_digit($id) ? StoreLink::with('store')->where('store_id', (int) $id)->first() : null;

        return $link && $link->store?->is_partner && hash_equals($link->token_hash, hash('sha256', $secret)) ? $link : null;
    }

    /** Another copy of Nuqta took over: its product numbers mean other things, so items are matched by name again. */
    public function claim(StoreLink $link, string $installation): void
    {
        if ($link->installation === $installation) {
            return;
        }
        DB::transaction(function () use ($link, $installation) {
            LinkItem::where('store_id', $link->store_id)->delete();
            $link->update(['installation' => $installation, 'menu_at' => null]);
        });
    }

    public static function linked(Store $store): bool
    {
        return StoreLink::where('store_id', $store->id)->whereNotNull('installation')->exists();
    }
}

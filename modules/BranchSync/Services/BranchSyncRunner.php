<?php

namespace Modules\BranchSync\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Modules\BranchSync\Models\OutboxEntry;
use Modules\BranchSync\Support\HeadOfficeLink;
use Modules\Catalog\Contracts\CatalogExchange;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Contracts\StockLevels;
use Throwable;

/**
 * Branch side of the sync, run by `branch:sync` every few minutes and by "Sync now":
 * send waiting orders (50 at a time), send the stock on hand, and take head office's
 * catalog when it changed. A failure stops the run; the next run starts again where it was.
 */
class BranchSyncRunner
{
    public const BATCH = 50;

    public function __construct(
        private CatalogExchange $exchange,
        private ProductCatalog $catalog,
        private StockLevels $stock,
    ) {}

    /** @return array{ok: bool, sent: int, pending: int, stock: int, catalog: ?array, error: ?string} */
    public function run(?HeadOfficeLink $link = null): array
    {
        $link ??= HeadOfficeLink::current();
        $result = ['ok' => false, 'sent' => 0, 'pending' => $this->pending(), 'stock' => 0, 'catalog' => null, 'error' => null];
        if (! $link->connected()) {
            return ['error' => 'not_connected'] + $result;
        }
        $http = $this->http($link);

        try {
            $hello = $http->post('hq/hello', ['pending' => $result['pending']])->throw()->json();

            while ($batch = OutboxEntry::whereNull('sent_at')->orderBy('id')->limit(self::BATCH)->get()->all()) {
                $response = $http->post('hq/orders', ['orders' => array_map(fn ($e) => $e->payload, $batch)]);
                if ($response->failed()) {
                    OutboxEntry::whereIn('id', array_map(fn ($e) => $e->id, $batch))->increment('attempts', 1, ['error' => mb_substr('HTTP '.$response->status(), 0, 255)]);
                    $response->throw();
                }
                $accepted = collect($response->json('results'))->where('status', 'accepted')->pluck('key')->all();
                $ids = collect($batch)->filter(fn ($e) => in_array((string) $e->payload['key'], $accepted, true))->pluck('id')->all();
                if (! $ids) {
                    break; // nothing taken: do not loop forever on the same batch
                }
                OutboxEntry::whereIn('id', $ids)->update(['sent_at' => now(), 'error' => null]);
                $result['sent'] += count($ids);
            }
            HeadOfficeLink::remember(['last_push_at' => now()->toIso8601String()]);

            $products = $this->catalog->findMany(array_keys($levels = $this->stock->onHand()));
            $items = [];
            foreach ($levels as $id => $quantity) {
                if (filled($products[$id]->sku ?? null)) {
                    $items[] = ['sku' => $products[$id]->sku, 'name' => $products[$id]->name, 'quantity' => $quantity];
                }
            }
            $http->post('hq/stock', ['items' => $items])->throw();
            $result['stock'] = count($items);

            $known = (int) HeadOfficeLink::state()['catalog_version'];
            if ((int) ($hello['catalog_version'] ?? 0) !== $known) {
                $snapshot = $http->get('hq/catalog')->throw()->json();
                $result['catalog'] = $this->exchange->import($snapshot, $link->pullPrices);
                HeadOfficeLink::remember(['catalog_version' => (int) $snapshot['version']]);
                $http->post('hq/hello', ['pending' => $this->pending(), 'catalog_version' => (int) $snapshot['version']]);
            }
            HeadOfficeLink::remember(['last_pull_at' => now()->toIso8601String(), 'error' => null]);
            $result['ok'] = true;
        } catch (Throwable $e) {
            $result['error'] = mb_substr($e->getMessage(), 0, 250);
            HeadOfficeLink::remember(['error' => $result['error'], 'failed_at' => now()->toIso8601String()]);
        }
        $result['pending'] = $this->pending();

        return $result;
    }

    public function pending(): int
    {
        return OutboxEntry::whereNull('sent_at')->count();
    }

    private function http(HeadOfficeLink $link): PendingRequest
    {
        return Http::baseUrl($link->url.'/api/v1/')->withToken($link->token)->acceptJson()->timeout(30)->connectTimeout(10);
    }
}

<?php

namespace Modules\WameedLink\Services;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\WameedLink\Support\Link;
use Throwable;

/** One exchange with Wameed: orders first (a customer waits), then the menu if it changed, then photos. */
class WameedSync
{
    private const PART = 150;

    private const PHOTOS = 10;

    public function __construct(private WameedApi $api, private WameedOrders $orders, private ShopMenu $menu, private ProductCatalog $catalog, private ChannelOrders $channels) {}

    /**
     * Tries a code out, and keeps it when Wameed knows it.
     *
     * @throws Throwable
     */
    public function connect(Link $link): array
    {
        $hello = $this->hello($link);
        $this->channels->ensureChannel(Link::CHANNEL, __('Wameed delivery'), 'web', '#2340d9');
        $link->save();
        Link::remember(['hello' => $hello, 'hello_at' => now()->toIso8601String()]);

        return $hello;
    }

    /** @return array{ok: bool, orders: int, menu: bool, error: ?string} */
    public function run(bool $now = false): array
    {
        $result = ['ok' => true, 'orders' => 0, 'menu' => false, 'error' => null];
        if (! Link::current() || (! $now && $this->later('retry_at'))) {
            return $result;
        }
        $lock = Cache::lock('wameed.sync', 300);
        if (! ($now ? $this->waitFor($lock) : $lock->get())) {
            return $result;
        }
        try {
            $result['orders'] = $this->orders->sync();
            Link::remember(['orders_at' => now()->toIso8601String(), 'error' => null, 'retry_at' => null]);
            $result['menu'] = $this->sendMenu($now);
            $this->sendPhotos();
            $said = Link::state()['hello_at'];
            if ($now || $result['menu'] || ! $said || CarbonImmutable::parse($said)->lt(now()->subMinutes(2))) {
                Link::remember(['hello' => $this->hello(Link::current()), 'hello_at' => now()->toIso8601String()]);
            }
        } catch (Throwable $e) {
            report_if(! $e instanceof RequestException && ! $e instanceof ConnectionException, $e);
            $status = $e instanceof RequestException ? $e->response->status() : null;
            $result = ['ok' => false, 'error' => self::say($e)] + $result;
            // A key that no longer works is not tried four times a minute.
            Link::remember(['error' => $result['error']] + ($status === 401 ? ['retry_at' => now()->addMinutes(5)->toIso8601String()] : []));
        } finally {
            $lock->release();
        }

        return $result;
    }

    public static function say(Throwable $e): string
    {
        return match (true) {
            $e instanceof RequestException => mb_substr((string) ($e->response->json('message') ?: 'HTTP '.$e->response->status()), 0, 250),
            $e instanceof ConnectionException => __('No connection to Wameed: it tries again by itself.'),
            default => mb_substr($e->getMessage(), 0, 250),
        };
    }

    private function hello(Link $link): array
    {
        $id = Setting::get('wameed_link.installation');
        if (! $id) {
            Setting::put('wameed_link.installation', $id = (string) Str::uuid());
        }

        return $this->api->http($link)->post('hello', ['installation' => $id, 'currency' => (string) config('pos.currency')])->throw()->json();
    }

    private function sendMenu(bool $now): bool
    {
        $state = Link::state();
        $version = $this->catalog->version();
        $options = Link::options();
        if (! $options['picked']) {
            return false;
        }
        // The version counts in seconds: another change may follow within the same one.
        if (! $now && (($state['menu_version'] === $version && ! $options['stock']) || $this->later('menu_retry_at'))) {
            return false;
        }
        $settled = now()->getTimestamp() - $version >= 2 ? $version : null;
        $menu = $this->menu->read((int) ($state['hello']['most_items'] ?? 1500));
        $hash = md5((string) json_encode($menu['items']));
        if ($menu['items'] === [] || $hash === $state['menu_hash']) {
            Link::remember(['menu_version' => $settled, 'left_out' => array_slice($menu['left_out'], 0, 50), 'left_out_count' => count($menu['left_out'])]);

            return false;
        }
        try {
            $parts = array_chunk($menu['items'], self::PART);
            $photos = [];
            foreach ($parts as $i => $part) {
                $photos = $this->api->http(timeout: 120)->post('menu', ['items' => $part, 'refs' => $i === count($parts) - 1 ? array_column($menu['items'], 'ref') : null])->throw()->json('photos');
            }
        } catch (Throwable $e) {
            Link::remember(['menu_retry_at' => now()->addMinutes(2)->toIso8601String()]);
            throw $e;
        }
        Link::remember([
            'menu_at' => now()->toIso8601String(), 'menu_hash' => $hash, 'menu_version' => $settled, 'menu_retry_at' => null, 'sent' => count($menu['items']),
            'photos' => array_intersect_key($menu['images'], array_flip($photos)), 'left_out' => array_slice($menu['left_out'], 0, 50), 'left_out_count' => count($menu['left_out']),
        ]);

        return true;
    }

    /** A few at a time, so that orders never wait for them. */
    private function sendPhotos(): void
    {
        $waiting = Link::state()['photos'];
        $disk = Storage::disk('public');
        foreach (array_slice($waiting, 0, self::PHOTOS, true) as $ref => $path) {
            if ($disk->exists($path) && $disk->size($path) <= 8 * 1024 * 1024) {
                $answer = $this->api->http(timeout: 60)->attach('photo', $disk->get($path), basename($path))->post('photo', ['ref' => (string) $ref]);
                if (! in_array($answer->status(), [404, 422], true)) {
                    $answer->throw();
                }
            }
            unset($waiting[$ref]);
            Link::remember(['photos' => $waiting]);
        }
    }

    private function later(string $key): bool
    {
        $at = Link::state()[$key];

        return $at !== null && CarbonImmutable::parse($at)->isFuture();
    }

    private function waitFor(Lock $lock): bool
    {
        try {
            return $lock->block(20);
        } catch (LockTimeoutException) {
            return false;
        }
    }
}

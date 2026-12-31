<?php

namespace Modules\Market\Actions;

use App\Core\Photos\PhotoStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Catalog\Contracts\ProductEditor;
use Modules\Market\Models\Change;
use Modules\Market\Models\LinkItem;
use Modules\Market\Models\Store;
use Modules\Market\Models\StoreLink;
use Modules\Market\Services\SellerMenu;
use Modules\Market\Services\StoreMenu;

/**
 * The menu as a store's own tills have it. New items and prices wait for approval like anything a seller enters
 * (SubmitChange); sold out and taken off count at once. Only what the store changed since last time is touched, so
 * what the management corrected or sent back here is not asked for again every minute.
 */
class ReceiveMenu
{
    public function __construct(private SubmitChange $submit, private ProductCatalog $catalog, private ProductEditor $editor, private PhotoStore $photos) {}

    /**
     * @param  list<array{ref: string, name: string, price: int, section: string, sizes: list<array{ref: string, name: string, price: int, available: bool}>, available: bool, photo: ?string}>  $items
     * @param  ?list<string>  $refs  everything the store sells, with the last part: items missing from it are taken off
     * @return list<string> items whose photo should be sent
     */
    public function __invoke(StoreLink $link, array $items, ?array $refs): array
    {
        $store = $link->store;
        $userId = $this->userOf($link);
        $this->settle($store);
        $live = $this->live($store);
        $rows = LinkItem::where('store_id', $store->id)->get()->keyBy('ref');
        $taken = $rows->pluck('product_id')->filter()->flip();
        $byName = collect($live)->reject(fn ($i) => isset($taken[$i['id']]))->keyBy(fn ($i) => $this->key($i['name']));
        $waiting = $store->changes()->open()->where('kind', 'item')->whereNull('target_id')->get()->keyBy(fn (Change $c) => $this->key($c->data['name']));

        foreach ($items as $item) {
            $row = $rows->get($item['ref']);
            if (! $row) {
                // The seller may have typed it here before the tills were linked.
                $same = $byName->pull($this->key($item['name']));
                $row = new LinkItem(['store_id' => $store->id, 'ref' => $item['ref'], 'product_id' => $same['id'] ?? null, 'change_id' => $same ? null : $waiting->pull($this->key($item['name']))?->id]);
            }
            $data = ['name' => $item['name'], 'price' => $item['price'], 'section' => $item['section'], 'sizes' => $item['sizes'], 'available' => $item['available'], 'photo' => $item['photo']];
            if (! $row->exists || $this->words($row->data) !== $this->words($data)) {
                $this->send($store, $userId, $row, $data, $live);
            }
            $row->fill(['data' => $data])->save();
            $rows[$item['ref']] = $row;
        }
        if ($refs !== null) {
            $rows->reject(fn (LinkItem $r) => in_array($r->ref, $refs, true))->each(fn (LinkItem $r) => $this->takeOff($r, $live));
            $link->update(['menu_at' => now()]);
        }
        $this->settle($store);

        return LinkItem::where('store_id', $store->id)->get()->filter(fn (LinkItem $r) => filled($r->data['photo'] ?? null) && $r->data['photo'] !== $r->photo && ($r->product_id !== null || $r->change_id !== null))->pluck('ref')->values()->all();
    }

    public function photo(StoreLink $link, string $ref, UploadedFile $file): void
    {
        $store = $link->store;
        $this->settle($store);
        $row = LinkItem::where('store_id', $store->id)->where('ref', $ref)->firstOrFail();
        $mark = $row->data['photo'];
        try {
            $path = $this->photos->put($file, 'products', $store->name.' · '.$row->data['name']);
        } catch (ValidationException) {
            $row->update(['photo' => $mark]); // not a photo we can open: not asked for again

            return;
        }
        if (! $this->send($store, $this->userOf($link), $row, $row->data, $this->live($store), $path)) {
            Storage::disk('public')->delete($path);
        }
        $row->fill(['photo' => $mark])->save();
    }

    /** Approved since: the item has its product now, with what the store says is sold out. */
    public function settle(Store $store): void
    {
        $rows = LinkItem::where('store_id', $store->id)->get();
        $changes = Change::whereIn('id', $rows->pluck('change_id')->filter())->get()->keyBy('id');
        foreach ($rows as $row) {
            if ($row->change_id !== null && ($change = $changes->get($row->change_id))?->state === 'approved') {
                $row->update(['product_id' => $change->target_id, 'change_id' => null]);
            }
        }
        $this->switchAvailability($store, $rows->whereNotNull('product_id'));
    }

    private function send(Store $store, int $userId, LinkItem $row, array $data, array $live, ?string $photo = null): bool
    {
        if ($row->product_id !== null && ! isset($live[$row->product_id])) {
            return false; // the management took it off here
        }
        $change = $row->product_id === null && $row->change_id !== null ? Change::open()->find($row->change_id) : null;
        $change = $this->submit->item($store, $userId, [
            'name' => $data['name'], 'price' => $data['price'], 'section' => $data['section'],
            'sizes' => array_map(fn ($s) => ['name' => $s['name'], 'price' => $s['price']], $data['sizes']),
            // The tills know no description: what was written here stays.
            'description' => $live[$row->product_id]['description'] ?? $change?->data['description'] ?? null,
        ] + ($photo ? ['photo' => $photo] : []), $row->product_id, $change?->id, menu: $live);
        if ($row->product_id === null) {
            $row->change_id = $change?->id;
        }

        return true;
    }

    private function takeOff(LinkItem $row, array $live): void
    {
        if ($row->product_id !== null) {
            Change::open()->where('store_id', $row->store_id)->where('kind', 'item')->where('target_id', $row->product_id)->get()->each->discard();
            if (isset($live[$row->product_id])) {
                $this->editor->deleteProduct($row->product_id);
            }
        } elseif ($row->change_id !== null) {
            Change::open()->find($row->change_id)?->discard();
        }
        $row->delete();
    }

    /** @param Collection<int, LinkItem> $rows */
    private function switchAvailability(Store $store, Collection $rows): void
    {
        $behind = $rows->filter(fn (LinkItem $r) => $r->availability != $this->availability($r->data));
        if ($behind->isEmpty()) {
            return;
        }
        $menu = [];
        foreach (app(StoreMenu::class)->sections($store) as $section) {
            foreach ($section['items'] as $item) {
                $menu[$item['id']] = $item;
            }
        }
        foreach ($behind as $row) {
            $want = $this->availability($row->data);
            $item = $menu[$row->product_id] ?? null;
            if ($item) {
                $this->catalog->setAvailable($row->product_id, $want['item']);
                foreach ($item['variants'] as $variant) {
                    if (isset($want['sizes'][$variant['name']])) {
                        $this->catalog->setAvailable($variant['id'], $want['sizes'][$variant['name']]);
                    }
                }
                $row->update(['availability' => $want]);
            }
        }
    }

    /** @return array{item: bool, sizes: array<string, bool>} */
    private function availability(array $data): array
    {
        return ['item' => (bool) $data['available'], 'sizes' => array_map('boolval', array_column($data['sizes'], 'available', 'name'))];
    }

    /** What needs approval when it changes. */
    private function words(array $data): array
    {
        return [$data['name'], $data['price'], $data['section'], array_map(fn ($s) => [$s['name'], $s['price']], $data['sizes'])];
    }

    private function live(Store $store): array
    {
        return app(SellerMenu::class)->live($store->refresh());
    }

    private function userOf(StoreLink $link): int
    {
        return (int) ($link->store->users()->value('users.id') ?? $link->user_id ?? abort(409, __('This store has no one who runs it.')));
    }

    private function key(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
    }
}

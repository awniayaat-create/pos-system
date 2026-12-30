<?php

namespace Modules\Market\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Market\Models\Change;
use Modules\Market\Models\Store;
use Modules\Market\Services\SellerMenu;

/** A seller's new item, new price or new details. It waits for the management, unless the store is trusted. */
class SubmitChange
{
    public const MOST_ITEMS = 1500;

    public function __construct(private ApplyChange $apply, private SellerMenu $menu) {}

    /**
     * @param  array{name: string, description?: ?string, price: int, section: string, sizes?: list<array{name: string, price: int}>, photo?: string}  $data
     * @param  ?int  $changeId  an item that is not live yet
     * @param  ?array  $menu  the live menu, when the caller has read it (a whole file at once)
     */
    public function item(Store $store, int $userId, array $data, ?int $productId = null, ?int $changeId = null, bool $approved = false, ?array $menu = null): ?Change
    {
        $live = null;
        if ($productId !== null) {
            $live = ($menu ?? $this->menu->live($store))[$productId] ?? abort(404);
        } elseif ($changeId === null && $menu === null && count($this->menu->live($store)) + $store->changes()->open()->where('kind', 'item')->whereNull('target_id')->count() >= self::MOST_ITEMS) {
            throw ValidationException::withMessages(['name' => __('The menu is full.')]);
        }
        $data = ['name' => trim($data['name']), 'description' => filled($data['description'] ?? null) ? trim($data['description']) : null, 'section' => SellerMenu::short(trim($data['section'])), 'sizes' => array_values($data['sizes'] ?? []), 'price' => $data['price']] + (isset($data['photo']) ? ['photo' => $data['photo']] : []);
        if ($data['sizes']) {
            $data['price'] = min(array_column($data['sizes'], 'price'));
        }
        $same = $live && ! isset($data['photo']) && array_diff_key($data, ['photo' => 1]) === ['name' => $live['name'], 'description' => $live['description'], 'section' => $live['section'], 'sizes' => $live['sizes'], 'price' => $live['price']];

        return $this->save($store, $userId, 'item', $productId, $data, $changeId, $same, $approved);
    }

    public function section(Store $store, int $userId, int $categoryId, string $name): ?Change
    {
        $sections = $this->menu->sections($store);
        $name = SellerMenu::short(trim($name));
        abort_unless(in_array($categoryId, $sections, true), 404);
        if (($sections[$name] ?? $categoryId) !== $categoryId) {
            throw ValidationException::withMessages(['name' => __('There is a section with this name.')]);
        }

        return $this->save($store, $userId, 'section', $categoryId, ['name' => $name], null, ($sections[$name] ?? null) === $categoryId);
    }

    /**
     * @param  array<string, mixed>  $data  only what differs from what customers see
     * @param  list<string>  $back  what was put back to what customers see
     */
    public function details(Store $store, int $userId, array $data, array $back = []): ?Change
    {
        $open = $store->changes()->open()->where('kind', 'store')->first();
        if ($open && array_intersect_key($open->data, array_flip($back)) !== []) {
            $open->update(['data' => array_diff_key($open->data, array_flip($back))]);
        }
        if ($data === []) {
            if ($open && $open->data === []) {
                $open->discard();
            }

            return null;
        }

        return $this->save($store, $userId, 'store', null, $data, $open?->id);
    }

    private function save(Store $store, int $userId, string $kind, ?int $target, array $data, ?int $changeId, bool $same = false, bool $approved = false): ?Change
    {
        $change = DB::transaction(function () use ($store, $userId, $kind, $target, $data, $changeId, $same) {
            Store::whereKey($store->id)->lockForUpdate()->first(); // one waiting change per item, however often it is tapped
            $open = $store->changes()->open()->where('kind', $kind)->lockForUpdate();
            $change = $changeId !== null ? $open->findOrFail($changeId) : ($target === null ? null : $open->where('target_id', $target)->first());
            if ($same) {
                $change?->discard(); // back to what is live

                return null;
            }
            $change ??= new Change(['store_id' => $store->id, 'kind' => $kind, 'target_id' => $target, 'rev' => 0]);
            $old = $change->data ?? [];
            foreach (Change::PHOTOS as $key) {
                if (isset($data[$key], $old[$key])) {
                    Storage::disk('public')->delete($old[$key]);
                } elseif (isset($old[$key])) {
                    $data[$key] = $old[$key]; // the photo sent before still counts
                }
            }
            $change->fill(['user_id' => $userId, 'data' => $kind === 'store' ? $data + $old : $data, 'state' => 'pending', 'reason' => null, 'rev' => $change->rev + 1])->save();

            return $change;
        });
        if ($change && ($store->auto_approve || $approved)) {
            ($this->apply)($change, $change->rev, $userId);
        }

        return $change;
    }
}

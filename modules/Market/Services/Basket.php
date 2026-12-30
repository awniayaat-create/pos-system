<?php

namespace Modules\Market\Services;

use App\Core\Money\Money;
use Carbon\CarbonImmutable;
use Modules\Market\Models\Account;
use Modules\Market\Models\Coupon;
use Modules\Market\Models\Store;
use Modules\Market\Support\MarketRejected;

/** Prices a cart and says what stands in the way of ordering it. The app shows the same answer before the customer confirms. */
class Basket
{
    public function __construct(private StoreMenu $menu) {}

    /**
     * @param  list<array{product_id: int, quantity: int, option_ids?: list<int>, note?: ?string}>  $lines
     * @return array{subtotal: int, discount: int, discount_label: ?string, delivery_fee: int, full_fee: int, total: int, free_over: ?int, coupon: ?array, coupon_error: ?string, problem: ?array{reason: string, message: string}, coupon_id: ?int}
     *
     * @throws MarketRejected when a line cannot be priced (off the menu, sold out, wrong options)
     */
    public function quote(Store $store, array $lines, bool $pickup, ?float $lat, ?float $lng, ?string $code = null, ?Account $account = null, ?string $dueAt = null): array
    {
        $subtotal = $this->subtotal($store, $lines);
        $km = $store->distanceTo($lat, $lng);
        $full = $pickup ? 0 : $store->feeAt($km);
        $fee = $store->free_over !== null && $subtotal >= $store->free_over ? 0 : $full;

        $coupon = null;
        $couponError = null;
        $discount = $store->offerOff($subtotal);
        $label = $discount ? __(':percent% off the food', ['percent' => $store->offer_percent]) : null;
        if (filled($code)) {
            [$coupon, $couponError] = $this->coupon($code, $store, $subtotal, $account);
            if ($coupon?->isFood()) {
                // The better of the two, never both.
                if ($coupon->off($subtotal) <= $discount) {
                    [$coupon, $couponError] = [null, __('This store\'s offer already saves you more.')];
                } else {
                    [$discount, $label] = [$coupon->off($subtotal), $coupon->title];
                }
            } elseif ($coupon && $pickup) {
                $coupon = null; // nothing to lower
            } elseif ($coupon) {
                $fee = min($fee, $coupon->fee);
            }
        }
        $at = $dueAt ? CarbonImmutable::parse($dueAt) : null;

        $problem = match (true) {
            ! $store->is_active => ['closed', __('This store does not take orders now.')],
            $store->isPaused() && (! $at || $at < $store->paused_until) => ['paused', __('The store is busy: it takes orders again at :time.', ['time' => $store->opensAt()])],
            ! $store->inHours($at) => ['closed', $at ? __('The store is closed at that time.') : __('The store is closed now.')],
            $subtotal < $store->min_order => ['min_order', __('The smallest order here is :amount.', ['amount' => Money::format($store->min_order)])],
            ! $pickup && ! $store->reaches($km) => ['too_far', __('Your address is outside this store\'s delivery area.')],
            default => null,
        };

        return [
            'subtotal' => $subtotal, 'delivery_fee' => $fee, 'full_fee' => $full, 'discount' => $discount, 'discount_label' => $label, 'total' => $subtotal - $discount + $fee, 'free_over' => $pickup ? null : $store->free_over,
            'coupon' => $coupon ? ['code' => $coupon->code, 'title' => $coupon->title] : null, 'coupon_error' => $couponError,
            'problem' => $problem ? ['reason' => $problem[0], 'message' => $problem[1]] : null,
            'coupon_id' => $coupon?->id,
        ];
    }

    private function subtotal(Store $store, array $lines): int
    {
        $menu = $this->menu->orderable($store);
        $subtotal = 0;
        foreach ($lines as $line) {
            $product = $menu[(int) $line['product_id']] ?? throw new MarketRejected('unknown_items', __('Some items are not on the menu.'), ['items' => [(int) $line['product_id']]]);
            if (! $product['available']) {
                throw new MarketRejected('sold_out', __(':name is not available now.', ['name' => $product['name']]), ['items' => [(int) $line['product_id']]]);
            }
            $subtotal += ($product['price'] + $this->extras($product, $line['option_ids'] ?? [])) * (int) $line['quantity'];
        }

        return $subtotal;
    }

    /** What the picked options add; each group's least and most choices hold. */
    private function extras(array $product, array $optionIds): int
    {
        $left = array_fill_keys(array_map('intval', $optionIds), true);
        $extra = 0;
        foreach ($product['groups'] as $group) {
            $picked = array_filter($group['options'], fn ($o) => isset($left[$o['id']]));
            if (count($picked) < $group['min'] || ($group['max'] > 0 && count($picked) > $group['max'])) {
                throw new MarketRejected('options', __('Pick the options of :name again.', ['name' => $product['name']]));
            }
            $extra += array_sum(array_column($picked, 'price'));
            foreach ($picked as $option) {
                unset($left[$option['id']]);
            }
        }
        if ($left) {
            throw new MarketRejected('options', __('Pick the options of :name again.', ['name' => $product['name']]));
        }

        return $extra;
    }

    /** @return array{0: ?Coupon, 1: ?string} the coupon, or why it does not apply */
    private function coupon(string $code, Store $store, int $subtotal, ?Account $account): array
    {
        $coupon = Coupon::where('code', mb_strtoupper(trim($code)))->lockForUpdate()->first();
        if (! $coupon || $coupon->isOver() || ($coupon->account_id && $coupon->account_id !== $account?->id)) {
            return [null, __('This code is not valid or has ended.')];
        }
        if ($coupon->store_id && $coupon->store_id !== $store->id) {
            return [null, __('This code is for another store.')];
        }
        if ($subtotal < $coupon->min_order) {
            return [null, __('This code needs an order of :amount or more.', ['amount' => Money::format($coupon->min_order)])];
        }
        $used = $coupon->orders(); // a cancelled order gives its code back
        if ($coupon->max_uses !== null && (clone $used)->count() >= $coupon->max_uses) {
            return [null, __('This code has been used up.')];
        }
        if ($account && (clone $used)->where('account_id', $account->id)->count() >= $coupon->per_account) {
            return [null, __('You have used this code already.')];
        }

        return [$coupon, null];
    }
}

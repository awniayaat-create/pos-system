<?php

namespace Modules\Channels\Services;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Contracts\CatalogExchange;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Catalog\Data\ProductData;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Data\ChannelOrderData;
use Modules\Channels\Events\ChannelOrderChanged;
use Modules\Channels\Models\Channel;
use Modules\Channels\Models\ChannelOrder;
use Modules\Channels\Support\ChannelOrderRejected;
use Modules\Orders\Contracts\KitchenQueue;
use Modules\Orders\Contracts\ProductOptions;
use Modules\Pricing\Contracts\PriceCalculator;
use Modules\Pricing\Data\PriceLine;

/**
 * Delivery and phone orders, from placed to delivered. They are priced at the
 * shop's own prices; the money is taken at a register (the paid order carries
 * the channel order's uuid), so stock, reports and the cash drawer work as usual.
 *
 *   new → accepted (sent to the kitchen) → ready → out (driver) → delivered
 *   any state before out → cancelled
 */
class ChannelOrderBook implements ChannelOrders
{
    private const NEXT = [
        'new' => ['accepted', 'cancelled'],
        'accepted' => ['ready', 'out', 'cancelled'],
        'ready' => ['out', 'delivered', 'cancelled'],
        'out' => ['delivered'],
        'delivered' => [],
        'cancelled' => [],
    ];

    public function __construct(private ProductCatalog $catalog, private PriceCalculator $prices, private KitchenQueue $kitchen, private ProductOptions $options) {}

    public function ensureChannel(string $code, string $name, string $kind = 'web', ?string $color = null): void
    {
        Channel::firstOrCreate(['code' => $code], ['name' => $name, 'kind' => $kind, 'color' => $color]);
    }

    public function place(string $channel, array $order, ?int $userId = null): ChannelOrderData
    {
        $ch = Channel::where('code', $channel)->first();
        if (! $ch || ! $ch->is_active) {
            throw new ChannelOrderRejected('channel', __('This channel is switched off.'), [], 403);
        }
        if (! empty($order['external_id']) && ($existing = $ch->orders()->where('external_id', $order['external_id'])->first())) {
            return $existing->toData(); // the app sent it twice
        }
        $this->throttle($ch);

        $feeAmount = isset($order['delivery_fee_amount']) ? max(0, (int) $order['delivery_fee_amount']) : null;
        $lines = ! empty($order['service_only']) && $feeAmount ? [] : $this->lines($order['lines'] ?? []);
        $fee = ! empty($order['delivery_fee']) || $feeAmount ? $this->feeLine($feeAmount) : null;
        if ($feeAmount && ! $fee) {
            throw new ChannelOrderRejected('fee_product', __('The delivery fee product is missing: check its SKU in the settings.'), [], 503);
        }
        $lines = $this->discounted($lines, (int) ($order['discount'] ?? 0));
        if ($fee) {
            $lines[] = $fee;
        }
        if (! $lines) {
            throw new ChannelOrderRejected('empty', __('The order has no items.'));
        }

        return $this->write($ch, $order, $lines, $userId);
    }

    public function takeIn(string $channel, array $order): ChannelOrderData
    {
        $ch = Channel::where('code', $channel)->firstOrFail();
        if ($existing = $ch->orders()->where('external_id', $order['external_id'])->first()) {
            return $existing->toData();
        }
        $products = $this->catalog->findMany(array_values(array_filter(array_column($order['lines'], 'product_id'))));
        $lines = array_map(function (array $l) use ($products) {
            $product = $products[$l['product_id'] ?? 0] ?? null;
            $note = $product ? (string) ($l['note'] ?? '') : implode(' · ', array_filter([$l['name'], $l['note'] ?? null]));

            return $this->line($product ?? $this->otherItem(), (float) $l['quantity'], $note, price: (int) $l['unit_price']);
        }, array_values($order['lines']));

        return $this->write($ch, $order, $this->discounted($lines, (int) ($order['discount'] ?? 0)));
    }

    public function findExternal(string $channel, string $externalId): ?ChannelOrderData
    {
        return ChannelOrder::where('external_id', $externalId)->whereHas('channel', fn ($q) => $q->where('code', $channel))->first()?->toData();
    }

    public function pausedUntil(string $channel): ?CarbonImmutable
    {
        $ch = Channel::where('code', $channel)->first();

        return $ch?->isPaused() ? $ch->paused_until->toImmutable() : null;
    }

    public function payWith(string $channel, ?int $methodId): void
    {
        Channel::where('code', $channel)->firstOrFail()->update(['payment_method_id' => $methodId]);
    }

    public function paidWith(string $channel): ?int
    {
        return Channel::where('code', $channel)->value('payment_method_id');
    }

    /** What an item the shop no longer has is sold as. */
    private function otherItem(): ProductData
    {
        $find = fn () => $this->catalog->findBySkus(['APP-ITEM'])['APP-ITEM'] ?? null;
        if (! $find()) {
            app(CatalogExchange::class)->import(['products' => [[
                'sku' => 'APP-ITEM', 'name' => __('Other item (app order)'), 'category' => null, 'type' => 'service', 'uom' => 'unit', 'price' => 0, 'is_active' => true, 'pos_visible' => false,
            ]]]);
        }

        return $find();
    }

    private function write(Channel $ch, array $order, array $lines, ?int $userId = null): ChannelOrderData
    {
        $priced = $this->prices->price(array_map(fn ($l) => PriceLine::fromArray($l), $lines));

        $made = DB::transaction(function () use ($ch, $order, $lines, $priced, $userId) {
            $today = ChannelOrder::whereDate('created_at', now()->toDateString())->lockForUpdate()->count();
            $made = ChannelOrder::create([
                'uuid' => (string) Str::uuid(),
                'channel_id' => $ch->id,
                'external_id' => $order['external_id'] ?? null,
                'state' => 'new',
                'number' => mb_strtoupper(mb_substr($ch->code, 0, 1)).'-'.str_pad((string) ($today + 1), 3, '0', STR_PAD_LEFT),
                'customer_id' => $order['customer_id'] ?? null,
                'customer_name' => $order['customer_name'] ?? null,
                'customer_phone' => $order['customer_phone'] ?? null,
                'address' => $order['address'] ?? null,
                'lat' => $order['lat'] ?? null,
                'lng' => $order['lng'] ?? null,
                'lines' => array_map(fn ($l) => array_diff_key($l, ['taxes' => 1]), $lines),
                'total' => $priced->total,
                'prepaid' => (bool) ($order['prepaid'] ?? false),
                'note' => $order['note'] ?? null,
                'due_at' => $order['due_at'] ?? null,
                'created_by' => $userId,
            ]);
            ChannelOrderChanged::dispatch($made->uuid, 'new', $ch->code);

            return $made;
        });

        if ($ch->auto_accept && ! $made->due_at?->isFuture()) {
            $this->accept($made);
        }

        return $made->refresh()->toData();
    }

    /**
     * The kitchen is busy: a paused channel takes nothing, and a channel (or all apps together)
     * takes at most so many orders per time slot. Phone orders are taken by a person who can say no.
     */
    private function throttle(Channel $ch): void
    {
        if ($ch->kind === 'phone') {
            return;
        }
        if ($ch->isPaused()) {
            throw new ChannelOrderRejected('paused', __('The kitchen is busy: try again later.'), ['retry_after' => (int) now()->diffInSeconds($ch->paused_until)], 503);
        }
        $minutes = max(5, (int) Setting::get('channels.slot_minutes', 15));
        $since = now()->subMinutes($minutes);
        $recent = ChannelOrder::where('created_at', '>=', $since)->where('state', '!=', 'cancelled')
            ->whereHas('channel', fn ($q) => $q->where('kind', '!=', 'phone'));
        $all = (int) Setting::get('channels.kitchen_max', 0);
        $mine = (clone $recent)->where('channel_id', $ch->id)->count();
        if (($ch->max_orders && $mine >= $ch->max_orders) || ($all > 0 && $recent->count() >= $all)) {
            throw new ChannelOrderRejected('busy', __('Too many orders right now: try again in a few minutes.'), ['retry_after' => $minutes * 60], 429);
        }
    }

    /** "Busy" for some minutes (0 = take orders again). */
    public function pause(Channel $ch, int $minutes, ?int $userId = null): void
    {
        $ch->update(['paused_until' => $minutes > 0 ? now()->addMinutes($minutes) : null]);
        Audit::log($minutes > 0 ? 'channel.paused' : 'channel.resumed', $ch, ['minutes' => $minutes], $userId);
        app(ChannelWebhooks::class)->send($ch, 'channel.paused', ['paused_until' => $ch->paused_until?->toIso8601String()]);
    }

    public function find(string $uuid): ?ChannelOrderData
    {
        return ChannelOrder::where('uuid', $uuid)->first()?->toData();
    }

    public function findMany(array $uuids): array
    {
        return ChannelOrder::with('channel')->whereIn('uuid', $uuids)->get()->mapWithKeys(fn (ChannelOrder $o) => [$o->uuid => $o->toData()])->all();
    }

    public function acceptOrder(string $uuid, ?string $by = null): ChannelOrderData
    {
        $order = ChannelOrder::where('uuid', $uuid)->firstOrFail();
        if ($order->state !== 'accepted') {
            $this->accept($order, $by);
        }

        return $order->toData();
    }

    public function markReady(string $uuid): ChannelOrderData
    {
        $order = ChannelOrder::where('uuid', $uuid)->firstOrFail();
        $this->move($order, 'ready', ['ready_at' => now()]);

        return $order->toData();
    }

    public function cancelOrder(string $uuid, string $reason, ?int $userId = null): ChannelOrderData
    {
        $order = ChannelOrder::where('uuid', $uuid)->firstOrFail();
        if ($order->state !== 'cancelled') {
            $this->cancel($order, $reason, $userId);
        }

        return $order->toData();
    }

    public function discard(array $uuids): int
    {
        $orders = ChannelOrder::whereIn('uuid', $uuids)->whereNull('paid_at')->get();
        foreach ($orders as $order) {
            if (in_array('cancelled', self::NEXT[$order->state] ?? [], true)) {
                $this->cancel($order, __('Sample order'));
            }
            $order->delete();
        }

        return $orders->count();
    }

    public function open(?string $channel = null): array
    {
        return ChannelOrder::open()->with('channel')
            ->when($channel, fn ($q) => $q->whereHas('channel', fn ($c) => $c->where('code', $channel)))
            ->orderBy('id')->limit(300)->get()->map->toData()->all();
    }

    public function forPhone(string $phone, int $limit = 5): array
    {
        $digits = substr(preg_replace('/\D+/', '', $phone), -10);
        if (strlen($digits) < 7) {
            return [];
        }

        return ChannelOrder::with('channel')->where('customer_phone', 'like', '%'.substr($digits, -4))->latest('id')->limit(50)->get()
            ->filter(fn (ChannelOrder $o) => substr(preg_replace('/\D+/', '', (string) $o->customer_phone), -10) === $digits)
            ->take($limit)->map->toData()->values()->all();
    }

    public function today(string $channel): array
    {
        return ChannelOrder::with('channel')->whereHas('channel', fn ($q) => $q->where('code', $channel))
            ->where('created_at', '>=', now()->startOfDay())->latest('id')->limit(200)->get()->map->toData()->all();
    }

    /** @return list<array> kitchen tickets to print */
    public function accept(ChannelOrder $order, ?string $by = null): array
    {
        $this->move($order, 'accepted', ['accepted_at' => now()]);
        $label = trim($order->number.' · '.$order->channel->name);

        return $this->kitchen->send($label, array_map(fn ($l) => [
            'product_id' => $l['product_id'], 'name' => $l['name'], 'quantity' => $l['quantity'], 'note' => $l['note'] ?? '', 'options' => array_column($l['options'] ?? [], 'name'),
        ], array_filter($order->lines, fn ($l) => empty($l['fee']))), $order->uuid, $by);
    }

    public function ready(ChannelOrder $order): void
    {
        if ($order->state === 'accepted') {
            $this->move($order, 'ready', ['ready_at' => now()]);
        }
    }

    public function dispatch(string $uuid, string $courier): ChannelOrderData
    {
        $order = ChannelOrder::where('uuid', $uuid)->firstOrFail();
        $this->move($order, 'out', ['out_at' => now(), 'courier' => mb_substr($courier, 0, 80)]);

        return $order->toData();
    }

    public function delivered(string $uuid): ChannelOrderData
    {
        $order = ChannelOrder::where('uuid', $uuid)->firstOrFail();
        $this->move($order, 'delivered', ['delivered_at' => now()]);

        return $order->toData();
    }

    public function cancel(ChannelOrder $order, string $reason, ?int $userId = null): void
    {
        if ($order->paid_at) {
            throw new ChannelOrderRejected('paid', __('This order is already paid: refund it at the register.'), [], 409);
        }
        $this->move($order, 'cancelled', ['cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 255)]);
        Audit::log('channel_order.cancelled', $order, ['number' => $order->number, 'reason' => $reason], $userId);
        if ($order->accepted_at) {
            // The kitchen hears that it can stop.
            $this->kitchen->send(trim($order->number.' · '.__('CANCELLED')), array_map(fn ($l) => [
                'product_id' => $l['product_id'], 'name' => $l['name'], 'quantity' => -(float) $l['quantity'], 'options' => array_column($l['options'] ?? [], 'name'),
            ], array_filter($order->lines, fn ($l) => empty($l['fee']))), $order->uuid);
        }
    }

    /** A register took the money (OrderPaid with the channel order's uuid). */
    public function paid(string $uuid, int $orderId): void
    {
        $order = ChannelOrder::where('uuid', $uuid)->whereNull('paid_at')->first();
        if (! $order) {
            return;
        }
        $order->update(['paid_at' => now(), 'pos_order_id' => $orderId]);
        ChannelOrderChanged::dispatch($order->uuid, 'paid', $order->channel->code);
    }

    public function move(ChannelOrder $order, string $state, array $extra = []): void
    {
        if ($order->state === $state) {
            return;
        }
        if (! in_array($state, self::NEXT[$order->state] ?? [], true)) {
            throw new ChannelOrderRejected('state', __('This order has moved on: the board was refreshed.'), ['state' => $order->state], 409);
        }
        $order->update(['state' => $state] + $extra);
        ChannelOrderChanged::dispatch($order->uuid, $state, $order->channel->code);
    }

    /** @return list<array> priced at the shop's prices; unknown and sold out items stop the order */
    private function lines(array $input): array
    {
        if (! $input) {
            throw new ChannelOrderRejected('empty', __('The order has no items.'));
        }
        $ids = array_filter(array_map(fn ($l) => isset($l['product_id']) ? (int) $l['product_id'] : null, $input));
        $bySku = array_map(fn ($p) => $p->id, $this->catalog->findBySkus(array_values(array_filter(array_map(
            fn ($l) => empty($l['product_id']) && ! empty($l['sku']) ? (string) $l['sku'] : null, $input)))));
        $ids = [...$ids, ...array_values($bySku)];
        $products = $this->catalog->findMany(array_values(array_unique($ids)));

        $lines = [];
        $unknown = [];
        $soldOut = [];
        foreach ($input as $i => $l) {
            $id = isset($l['product_id']) ? (int) $l['product_id'] : ($bySku[(string) ($l['sku'] ?? '')] ?? null);
            /** @var ProductData|null $product */
            $product = $id ? ($products[$id] ?? null) : null;
            $qty = (float) $l['quantity'];
            if (! $product || $qty <= 0) {
                $unknown[] = $l['product_id'] ?? $l['sku'] ?? $i;

                continue;
            }
            if (! $product->available) {
                $soldOut[] = ['product_id' => $product->id, 'sku' => $product->sku, 'name' => $product->name];

                continue;
            }
            $picked = $this->options->resolve($product->id, array_values(array_unique(array_map('intval', $l['option_ids'] ?? []))));
            if ($picked === null) {
                $unknown[] = $product->id;

                continue;
            }
            $lines[] = $this->line($product, $qty, (string) ($l['note'] ?? ''), options: $picked);
        }
        if ($unknown) {
            throw new ChannelOrderRejected('unknown_items', __('Some items are not on the menu.'), ['items' => $unknown]);
        }
        if ($soldOut) {
            throw new ChannelOrderRejected('sold_out', __('Some items are sold out.'), ['items' => $soldOut]);
        }

        return $lines;
    }

    private function line(ProductData $product, float $qty, string $note = '', bool $fee = false, ?int $price = null, array $options = ['extra' => 0, 'options' => []]): array
    {
        return [
            'key' => (string) Str::uuid(),
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.'),
            'unit_price' => ($price ?? $product->price) + $options['extra'],
            'note' => mb_substr($note, 0, 255),
            'taxes' => array_map(fn ($t) => $t->toArray(), $product->taxes),
        ] + ($options['options'] ? ['options' => $options['options']] : []) + ($fee ? ['fee' => true] : []);
    }

    /** Shares money off between the items by their price, so refunding one gives back its part. */
    private function discounted(array $lines, int $discount): array
    {
        $gross = array_map(fn ($l) => $this->prices->price([PriceLine::fromArray(['taxes' => []] + $l)])->total, $lines);
        $all = array_sum($gross);
        $left = $discount = min($discount, $all);
        if ($discount <= 0) {
            return $lines;
        }
        foreach ($lines as $i => $line) {
            $share = $i === array_key_last($lines) ? $left : Money::divRound($discount * $gross[$i], $all);
            $left -= $share = min($share, $left);
            if ($share > 0) {
                $lines[$i]['discount_amount'] = $share;
            }
        }

        return $lines;
    }

    /** The delivery fee is a product (a service), so it is priced and reported like any other line. */
    private function feeLine(?int $amount = null): ?array
    {
        $sku = (string) Setting::get('channels.delivery_fee_sku', 'DELIVERY');
        $hit = $this->catalog->findBySkus([$sku])[$sku] ?? null;

        return $hit && ($amount ?? $hit->price) > 0 ? $this->line($hit, 1, '', true, $amount) : null;
    }
}

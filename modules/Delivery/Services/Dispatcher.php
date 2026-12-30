<?php

namespace Modules\Delivery\Services;

use App\Models\Setting;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Data\ChannelOrderData;
use Modules\Channels\Support\ChannelOrderRejected;
use Modules\Delivery\Models\DeliveryRun;
use Modules\Delivery\Models\Driver;

/**
 * Gives delivery orders to the shop's own drivers and keeps what each driver
 * carries: an order not paid on the app is cash the driver collects and brings
 * back; it is taken at the register like any payment ("To collect").
 */
class Dispatcher
{
    public function __construct(private ChannelOrders $orders) {}

    public function assign(string $uuid, Driver $driver): ChannelOrderData
    {
        abort_unless($driver->is_active, 422, __('This driver is switched off.'));
        $order = $this->orders->find($uuid) ?? abort(404);
        if (! in_array($order->state, ['accepted', 'ready', 'out'], true)) {
            throw new ChannelOrderRejected('state', __('Only orders from the kitchen can go out.'), [], 409);
        }

        return DB::transaction(function () use ($order, $driver) {
            DeliveryRun::updateOrCreate(['channel_order_uuid' => $order->uuid], [
                'driver_id' => $driver->id,
                'number' => $order->number,
                'to_collect' => $order->prepaid || $order->paid ? 0 : $order->total,
                'out_at' => now(),
                'delivered_at' => null,
            ]);

            return $order->state === 'out' ? $order : $this->orders->dispatch($order->uuid, $driver->name);
        });
    }

    /**
     * Ready orders no driver has yet. Delivery apps send their own couriers, so theirs are left out.
     *
     * @return list<ChannelOrderData>
     */
    public function pool(): array
    {
        if (! Setting::get('delivery.driver_pool', true)) {
            return [];
        }

        return array_values(array_filter($this->orders->open(), fn (ChannelOrderData $o) => $o->state === 'ready' && $o->address && $o->channelKind !== 'app'));
    }

    /** A driver takes an order from the pool. The first one gets it: the run's uuid is unique. */
    public function claim(string $uuid, Driver $driver): ChannelOrderData
    {
        abort_unless($driver->is_active, 422, __('This driver is switched off.'));
        $order = collect($this->pool())->firstWhere('uuid', $uuid);
        if (! $order) {
            throw new ChannelOrderRejected('taken', __('Another driver took this order.'), [], 409);
        }

        try {
            return DB::transaction(function () use ($order, $driver) {
                DeliveryRun::create([
                    'channel_order_uuid' => $order->uuid,
                    'driver_id' => $driver->id,
                    'number' => $order->number,
                    'to_collect' => $order->prepaid || $order->paid ? 0 : $order->total,
                    'out_at' => now(),
                ]);

                return $this->orders->dispatch($order->uuid, $driver->name);
            });
        } catch (UniqueConstraintViolationException) {
            throw new ChannelOrderRejected('taken', __('Another driver took this order.'), [], 409);
        }
    }

    public function delivered(string $uuid): ChannelOrderData
    {
        $order = $this->orders->find($uuid) ?? abort(404);
        if ($order->state !== 'delivered') {
            $order = $this->orders->delivered($uuid);
        }
        $this->markRun($uuid);

        return $order;
    }

    public function markRun(string $uuid): void
    {
        DeliveryRun::where('channel_order_uuid', $uuid)->whereNull('delivered_at')->update(['delivered_at' => now()]);
    }

    /**
     * Each active driver today: trips out now, delivered, and cash still with the driver.
     *
     * @return list<array{id: int, name: string, phone: ?string, out: int, delivered: int, cash: int, minutes: ?int}>
     */
    public function board(): array
    {
        $runs = DeliveryRun::where('out_at', '>=', now()->startOfDay())->get()->groupBy('driver_id');

        return Driver::where('is_active', true)->orderBy('name')->get()->map(function (Driver $d) use ($runs) {
            $mine = $runs[$d->id] ?? collect();
            $done = $mine->whereNotNull('delivered_at');
            $cash = 0;
            foreach ($done->where('to_collect', '>', 0) as $run) {
                $order = $this->orders->find($run->channel_order_uuid);
                if ($order && ! $order->paid) {
                    $cash += $run->to_collect;
                }
            }
            $minutes = $done->count() ? (int) round($done->avg(fn ($r) => $r->out_at->diffInMinutes($r->delivered_at))) : null;

            return ['id' => $d->id, 'name' => $d->name, 'phone' => $d->phone, 'out' => $mine->whereNull('delivered_at')->count(), 'delivered' => $done->count(), 'cash' => $cash, 'minutes' => $minutes];
        })->all();
    }
}

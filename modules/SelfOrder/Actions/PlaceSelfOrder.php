<?php

namespace Modules\SelfOrder\Actions;

use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Data\ChannelOrderData;
use Modules\Channels\Support\ChannelOrderRejected;
use Modules\SelfOrder\Models\OrderPoint;

/**
 * A customer's order from a table's QR code or a kiosk. It becomes a channel
 * order ("self"): the cashier accepts it (or the channel accepts by itself),
 * the kitchen gets it, and it is paid at the register like any other.
 */
class PlaceSelfOrder
{
    public const CHANNEL = 'self';

    public function __construct(private ChannelOrders $orders, private ProductCatalog $catalog) {}

    /**
     * @param  array{lines: list<array{product_id: int, quantity: int, note?: ?string}>, name?: ?string, phone?: ?string, takeaway?: bool, note?: ?string}  $data
     *
     * @throws ChannelOrderRejected
     */
    public function __invoke(OrderPoint $point, array $data): ChannelOrderData
    {
        $products = $this->catalog->findMany(array_map(fn ($l) => (int) $l['product_id'], $data['lines']));
        foreach ($data['lines'] as $line) {
            $product = $products[(int) $line['product_id']] ?? null;
            if (! $product || ! $product->available) {
                throw new ChannelOrderRejected('sold_out', __(':name is not available now.', ['name' => $product?->name ?? '#'.$line['product_id']]), [], 422);
            }
        }

        $this->orders->ensureChannel(self::CHANNEL, __('Self-ordering'), 'web', '#0d9488');
        $where = $point->name.(! empty($data['takeaway']) ? ' · '.__('Takeaway') : '');

        return $this->orders->place(self::CHANNEL, [
            'customer_name' => trim(($data['name'] ?? '').' — '.$where, ' —'),
            'customer_phone' => $data['phone'] ?? null,
            'note' => $data['note'] ?? null,
            'lines' => array_map(fn ($l) => ['product_id' => (int) $l['product_id'], 'quantity' => (int) $l['quantity'], 'note' => $l['note'] ?? null], $data['lines']),
        ]);
    }
}

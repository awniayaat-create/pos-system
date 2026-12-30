<?php

namespace Modules\Orders\Actions;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use App\Core\Permissions\Approvals;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Catalog\Data\TaxData;
use Modules\Orders\Contracts\AgreedPrices;
use Modules\Orders\Contracts\ComboMenus;
use Modules\Orders\Contracts\CustomerAccounts;
use Modules\Orders\Contracts\OrderPricing;
use Modules\Orders\Contracts\ProductOptions;
use Modules\Orders\Contracts\PromotionPolicy;
use Modules\Orders\Contracts\StoredValue;
use Modules\Orders\Events\OrderPaid;
use Modules\Orders\Models\Order;
use Modules\Orders\Models\OrderLine;
use Modules\Orders\Support\OrderRejected;
use Modules\Payments\Contracts\PaymentMethods;
use Modules\Payments\Enums\PaymentType;
use Modules\Pricing\Contracts\PriceCalculator;
use Modules\Pricing\Data\PriceLine;
use Modules\Sessions\Contracts\PosSessions;

/**
 * Records one order sent by the cashier screen (a sale, or a refund when it
 * names refunded_order_id). Idempotent on client_uuid.
 *
 * The money has already changed hands when this runs (possibly offline, hours
 * ago), so policy problems never lose the sale: a price or discount the
 * cashier was not allowed to give is recorded, flagged for the manager and
 * written to the audit log. Only orders that make no sense are rejected
 * (unknown product, unpaid, over-refunded, closed session).
 */
class RecordOrder
{
    public function __construct(
        private ProductCatalog $catalog,
        private PriceCalculator $pricing,
        private PaymentMethods $methods,
        private PosSessions $sessions,
        private Approvals $approvals,
        private CustomerAccounts $customers,
        private PromotionPolicy $promotions,
        private ProductOptions $options,
        private AgreedPrices $agreed,
        private StoredValue $storedValue,
        private OrderPricing $orderPricing,
        private ComboMenus $combos,
    ) {}

    /**
     * @param  array<string, mixed>  $input  validated by SyncOrdersRequest
     * @return array{order: Order, duplicate: bool}
     *
     * @throws OrderRejected
     */
    public function __invoke(array $input, User $user): array
    {
        if ($existing = Order::where('client_uuid', $input['client_uuid'])->first()) {
            return ['order' => $existing, 'duplicate' => true];
        }

        $session = $this->sessions->session((int) $input['session_id']) ?? throw new OrderRejected('session_unknown', __('Unknown session.'));
        if (! $session->isOpen()) {
            throw new OrderRejected('session_closed', __('The session is closed.'));
        }
        $config = $this->sessions->config($session->configId);

        $cashier = $this->approvals->approverFromToken($input['cashier_token'] ?? null, 'pos.sell') ?? $user;
        $flags = [];
        $approvals = [];

        $products = $this->catalog->findMany(array_column($input['lines'], 'product_id'));
        $refundOf = isset($input['refunded_order_id']) ? Order::with('lines')->find($input['refunded_order_id']) : null;
        $isRefund = $refundOf !== null;
        if (isset($input['refunded_order_id']) && ! $refundOf) {
            throw new OrderRejected('refund_unknown', __('The order to refund was not found.'));
        }

        $orderedAt = isset($input['ordered_at']) ? CarbonImmutable::parse($input['ordered_at']) : CarbonImmutable::now();

        // Price list and order type (dine-in with service, delivery prices…). A refund keeps the original's.
        $pricelistId = isset($input['pricelist_id']) ? (int) $input['pricelist_id'] : null;
        if ($pricelistId && ! $isRefund && ! $this->orderPricing->pricelistExists($pricelistId)) {
            $flags[] = ['type' => 'pricelist_unknown', 'pricelist_id' => $pricelistId];
            $pricelistId = null;
        }
        $orderType = isset($input['order_type_id']) ? $this->orderPricing->orderType((int) $input['order_type_id']) : null;
        if (isset($input['order_type_id']) && ! $orderType && ! $isRefund) {
            $flags[] = ['type' => 'order_type_unknown', 'order_type_id' => (int) $input['order_type_id']];
        }
        $servicePercent = $isRefund ? (string) (float) $refundOf->service_percent : ($orderType['service_percent'] ?? '0');
        if ($isRefund) {
            $pricelistId = $refundOf->pricelist_id;
            $orderType = $refundOf->order_type_id ? ['id' => $refundOf->order_type_id, 'name' => $refundOf->order_type] : null;
        }
        $combos = [];
        $agreed = $isRefund || ! isset($input['channel']) ? [] : $this->agreed->forOrder((string) $input['client_uuid']);

        $agreedOff = $agreed ? $this->agreed->discountsForOrder((string) $input['client_uuid']) : [];

        $lineDiscounts = [];
        $lineOptions = [];
        $catalogPrices = [];

        // Lines: product, quantity sign, prices and discounts allowed?
        $maxDiscount = (string) Setting::get('pricing.max_discount_percent', 20);
        $priceLines = [];
        foreach ($input['lines'] as $i => $line) {
            $product = $products[$line['product_id']] ?? throw new OrderRejected('product_unknown', __('Unknown product.'));
            $qty = (string) $line['quantity'];
            if ($isRefund !== str_starts_with($qty, '-') || (float) $qty == 0.0) {
                throw new OrderRejected('quantity', __('Sales need positive quantities and refunds negative ones.'));
            }

            // Options (size, extras) add to the catalog price; a refund keeps the original line's.
            if ($isRefund) {
                $original = $refundOf->lines->firstWhere('id', $line['refunded_line_id'] ?? null);
                $picked = ['extra' => array_sum(array_column($original?->options ?? [], 'price')), 'options' => $original?->options ?? []];
            } else {
                $optionIds = array_values(array_unique(array_map('intval', $line['option_ids'] ?? [])));
                $picked = $this->options->resolve($product->id, $optionIds);
                if ($picked === null) {
                    $flags[] = ['type' => 'option_unknown', 'line' => $i, 'options' => $optionIds];
                    $picked = ['extra' => 0, 'options' => []];
                }
            }
            $lineOptions[$i] = $picked['options'];
            $listPrice = $pricelistId && ! $isRefund ? $this->orderPricing->unitPrice($pricelistId, $product, $qty, $orderedAt) : null;
            $catalogPrice = ($listPrice ?? $product->price) + $picked['extra'];

            $unitPrice = (int) $line['unit_price'];
            if (in_array($unitPrice, $agreed[$product->id] ?? [], true)) {
                $catalogPrice = $unitPrice; // what the customer was promised when ordering
            }
            if (isset($line['combo']) && ! $isRefund) {
                // A combo's items share its price: checked together below.
                $key = (string) $line['combo']['key'];
                $combos[$key]['product_id'] ??= (int) $line['combo']['product_id'];
                $combos[$key]['lines'][] = $i;
                $combos[$key]['quantity'] ??= $qty;
                $combos[$key]['same'] = ($combos[$key]['same'] ?? true) && $combos[$key]['product_id'] === (int) $line['combo']['product_id'] && $combos[$key]['quantity'] === $qty;
                $catalogPrice = $unitPrice;
            } elseif ($unitPrice !== $catalogPrice && ! $isRefund) {
                if (! $this->allowed($cashier, 'pos.price_override', $input['approvals']['price'] ?? null, $approvals)) {
                    $flags[] = ['type' => 'price_not_allowed', 'line' => $i, 'catalog' => $catalogPrice, 'sold' => $unitPrice];
                }
            }
            $catalogPrices[$i] = $catalogPrice;

            $discount = (string) ($line['discount_percent'] ?? '0');
            $amount = (int) ($line['discount_amount'] ?? 0);
            $promotionId = isset($line['promotion_id']) ? (int) $line['promotion_id'] : null;

            if ($isRefund) {
                // A refund gives back what was paid: the fixed discount follows the original line, by quantity.
                $original = $refundOf->lines->firstWhere('id', $line['refunded_line_id'] ?? null);
                $amount = $original && (int) $original->discount_amount > 0
                    ? Money::divRound((int) $original->discount_amount * Money::fromMajor(ltrim($qty, '-'), 3), max(1, Money::fromMajor((string) $original->quantity, 3)))
                    : 0;
                $promotionId = $original?->promotion_id;
            } elseif (Money::fromMajor($discount, 3) > 0 || $amount > 0) {
                $promo = $promotionId ? $this->promotions->discountFor($promotionId, $product, $qty, $unitPrice, $orderedAt) : null;
                $covered = $promo && Money::fromMajor($discount, 3) <= Money::fromMajor($promo['percent'], 3) && $amount <= $promo['amount'];
                if (! $covered && Money::fromMajor($discount, 3) === 0 && ($promised = array_search($amount, $agreedOff[$product->id] ?? [], true)) !== false) {
                    unset($agreedOff[$product->id][$promised]); // each promise is for one line
                    $promotionId = null;
                    $covered = true;
                }
                if (! $covered) {
                    $promotionId = null;
                    $needed = Money::fromMajor($discount, 3) > Money::fromMajor($maxDiscount, 3) ? 'pos.discount_over_limit' : 'pos.discount';
                    if (! $this->allowed($cashier, $needed, $input['approvals']['discount'] ?? null, $approvals)) {
                        $flags[] = ['type' => 'discount_not_allowed', 'line' => $i, 'percent' => $discount, 'amount' => $amount];
                    }
                }
            } else {
                $promotionId = null;
            }
            $lineDiscounts[$i] = ['amount' => $amount, 'promotion_id' => $promotionId];

            $priceLines[] = new PriceLine($unitPrice, $qty, $this->taxesFor($product->taxes, $line), $discount, $amount);
        }

        // Combos: the items' prices must add up to the combo's price and the picks must make the combo.
        $comboNames = [];
        foreach ($combos as $key => $combo) {
            $lines = array_map(fn ($i) => $input['lines'][$i], $combo['lines']);
            $resolved = $combo['same'] ? $this->combos->resolve($combo['product_id'], array_map(fn ($l) => (int) $l['combo']['item_id'], $lines)) : null;
            $matches = $resolved !== null;
            foreach ($lines as $l) {
                $matches = $matches && ($resolved['products'][(int) $l['combo']['item_id']] ?? null) === (int) $l['product_id'];
            }
            $comboProduct = $this->catalog->find($combo['product_id']);
            $expected = null;
            if ($matches && $comboProduct) {
                $base = ($pricelistId ? $this->orderPricing->unitPrice($pricelistId, $comboProduct, $combo['quantity'], $orderedAt) : null) ?? $comboProduct->price;
                $expected = $base + $resolved['extra'];
            }
            $sold = array_sum(array_map(fn ($l) => (int) $l['unit_price'], $lines));
            if ($expected !== $sold && ! $this->allowed($cashier, 'pos.price_override', $input['approvals']['price'] ?? null, $approvals)) {
                $flags[] = ['type' => 'combo_not_valid', 'combo' => $combo['product_id'], 'expected' => $expected, 'sold' => $sold];
            }
            if ($expected !== $sold) {
                foreach ($combo['lines'] as $i) {
                    $catalogPrices[$i] = -1; // marked as a changed price
                }
            }
            $comboNames[$key] = $resolved['name'] ?? $comboProduct?->name ?? '';
        }

        $orderDiscount = (string) ($input['order_discount_percent'] ?? '0');
        if (Money::fromMajor($orderDiscount, 3) > 0) {
            $needed = Money::fromMajor($orderDiscount, 3) > Money::fromMajor($maxDiscount, 3) ? 'pos.discount_over_limit' : 'pos.discount';
            if (! $this->allowed($cashier, $needed, $input['approvals']['discount'] ?? null, $approvals)) {
                $flags[] = ['type' => 'discount_not_allowed', 'line' => null, 'percent' => $orderDiscount];
            }
        }

        if ($isRefund) {
            $this->checkRefund($refundOf, $input['lines']);
            if (! $this->allowed($cashier, 'pos.refund', $input['approvals']['refund'] ?? null, $approvals)) {
                $flags[] = ['type' => 'refund_not_allowed'];
            }
        }

        $priced = $this->pricing->price($priceLines, $orderDiscount, (int) Setting::get('pricing.cash_rounding', 0), (string) Setting::get('pricing.rounding_mode', 'nearest'), $servicePercent);
        if (isset($input['total']) && (int) $input['total'] !== $priced->total) {
            $flags[] = ['type' => 'total_mismatch', 'device' => (int) $input['total'], 'server' => $priced->total];
        }

        $customerId = isset($input['customer_id']) ? (int) $input['customer_id'] : null;
        if ($customerId && ! $this->customers->exists($customerId)) {
            throw new OrderRejected('customer_unknown', __('Unknown customer.'));
        }
        // A tip is paid with the order, on top of its total (sales only).
        $tip = $isRefund ? 0 : (int) ($input['tip'] ?? 0);
        $payments = $this->payments($input['payments'], $config->paymentMethodIds, $priced->total + $tip, $isRefund, $customerId);

        // Credit beyond the customer's limit: the goods are gone, so record it and tell the manager.
        $credit = $payments['credit'];
        if ($customerId && $credit > 0 && ($available = $this->customers->creditAvailable($customerId)) !== null && $credit > $available) {
            if (! $this->allowed($cashier, 'customers.credit_over_limit', $input['approvals']['credit'] ?? null, $approvals)) {
                $flags[] = ['type' => 'credit_limit', 'credit' => $credit, 'available' => $available];
            }
        }

        // Gift cards and points: the till already took them, so a problem is recorded, not refused.
        foreach ($payments['stored'] as $row) {
            if ($row['amount'] > 0 && ($problem = $this->storedValue->problem($row['type'], $row['reference'], $row['amount'], $customerId))) {
                $flags[] = ['type' => 'stored_value', 'method' => $row['type']->value, 'reference' => $row['reference'], 'amount' => $row['amount'], 'problem' => $problem];
            }
        }

        return DB::transaction(function () use ($customerId, $input, $session, $cashier, $flags, $approvals, $isRefund, $refundOf, $products, $priced, $payments, $orderDiscount, $lineDiscounts, $lineOptions, $catalogPrices, $pricelistId, $orderType, $servicePercent, $tip, $comboNames) {
            $order = Order::create([
                'client_uuid' => $input['client_uuid'],
                'pos_session_id' => $session->id,
                'pos_config_id' => $session->configId,
                'number' => $input['local_number'] ?? $this->nextNumber($session->id, $session->name()),
                'user_id' => $cashier->id,
                'customer_id' => $input['customer_id'] ?? null,
                'channel' => $input['channel'] ?? null,
                'pricelist_id' => $pricelistId,
                'order_type_id' => $orderType['id'] ?? null,
                'order_type' => $orderType['name'] ?? null,
                'state' => 'paid',
                'is_refund' => $isRefund,
                'refunded_order_id' => $refundOf?->id,
                'order_discount_percent' => $orderDiscount,
                'subtotal' => $priced->subtotal,
                'tax_total' => $priced->tax,
                'discount_total' => $priced->discount,
                'service_percent' => $servicePercent,
                'service_charge' => $priced->service,
                'rounding' => $priced->rounding,
                'total' => $priced->total,
                'tip' => $tip,
                'paid_total' => array_sum(array_column($payments['rows'], 'amount')),
                'change' => $payments['change'],
                'note' => $input['note'] ?? null,
                'flags' => $flags ?: null,
                'approvals' => $approvals ?: null,
                'ordered_at' => isset($input['ordered_at']) ? CarbonImmutable::parse($input['ordered_at']) : now(),
                'synced_at' => now(),
            ]);

            $taxNames = [];
            foreach ($products as $product) {
                foreach ($product->taxes as $tax) {
                    $taxNames[$tax->id] = $tax->name;
                }
            }
            foreach ($input['lines'] as $i => $line) {
                $product = $products[$line['product_id']];
                $p = $priced->lines[$i];
                $order->lines()->create([
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'options' => $lineOptions[$i] ?: null,
                    'combo' => isset($line['combo']) ? [
                        'key' => (string) $line['combo']['key'], 'product_id' => (int) $line['combo']['product_id'], 'item_id' => (int) $line['combo']['item_id'],
                        'name' => $comboNames[(string) $line['combo']['key']] ?? ($isRefund ? ($refundOf->lines->firstWhere('id', $line['refunded_line_id'] ?? null)?->combo['name'] ?? null) : null),
                    ] : null,
                    'serials' => array_values(array_filter(array_map(fn ($s) => trim((string) $s), $line['serials'] ?? []), 'strlen')) ?: null,
                    'quantity' => $line['quantity'],
                    'uom' => $product->uom,
                    'unit_price' => (int) $line['unit_price'],
                    'price_overridden' => (int) $line['unit_price'] !== $catalogPrices[$i],
                    'discount_percent' => $line['discount_percent'] ?? 0,
                    'discount_amount' => $lineDiscounts[$i]['amount'],
                    'promotion_id' => $lineDiscounts[$i]['promotion_id'],
                    'gross' => $p['gross'],
                    'discount' => $p['discount'],
                    'subtotal' => $p['subtotal'],
                    'tax' => $p['tax'],
                    'total' => $p['total'],
                    'unit_cost' => $product->cost,
                    'taxes' => array_map(fn ($t) => $t + ['name' => $taxNames[$t['id']] ?? ''], $p['taxes']),
                    'note' => $line['note'] ?? null,
                    'refunded_line_id' => $line['refunded_line_id'] ?? null,
                ]);
            }

            foreach ($payments['rows'] as $row) {
                $order->payments()->create($row + ['pos_session_id' => $session->id, 'paid_at' => $order->ordered_at]);
            }
            foreach ($payments['stored'] as $row) {
                $this->storedValue->spend($row['type'], $row['reference'], $row['amount'], $customerId, $order->id, $cashier->id);
            }

            foreach ($flags as $flag) {
                Audit::log('order.'.$flag['type'], $order, $flag, $cashier->id);
            }
            if ($isRefund) {
                Audit::log('order.refunded', $order, ['refund_of' => $refundOf->number, 'total' => $order->total], $cashier->id, $approvals['pos.refund'] ?? null);
            }

            OrderPaid::dispatch($order->toData());

            return ['order' => $order, 'duplicate' => false];
        });
    }

    /** May the cashier do it, or did someone allowed approve it? Records the approver. */
    private function allowed(User $cashier, string $permission, ?string $token, array &$approvals): bool
    {
        if ($cashier->hasPermission($permission)) {
            return true;
        }
        if ($approver = $this->approvals->approverFromToken($token, $permission)) {
            $approvals[$permission] = $approver->id;

            return true;
        }

        return false;
    }

    /**
     * Taxes as the catalog has them now.
     *
     * @param  list<TaxData>  $taxes
     */
    private function taxesFor(array $taxes, array $line): array
    {
        return array_map(fn (TaxData $t) => ['id' => $t->id, 'type' => $t->type, 'amount' => $t->amount, 'price_include' => $t->priceInclude], $taxes);
    }

    private function checkRefund(Order $original, array $lines): void
    {
        if ($original->is_refund) {
            throw new OrderRejected('refund_of_refund', __('A refund cannot be refunded.'));
        }
        $alreadyRefunded = OrderLine::whereIn('refunded_line_id', $original->lines->pluck('id'))
            ->groupBy('refunded_line_id')->selectRaw('refunded_line_id, SUM(quantity) as qty')->pluck('qty', 'refunded_line_id');

        $requested = [];
        foreach ($lines as $line) {
            $id = $line['refunded_line_id'] ?? null;
            $originalLine = $original->lines->firstWhere('id', $id);
            if (! $originalLine || $originalLine->product_id !== (int) $line['product_id']) {
                throw new OrderRejected('refund_line', __('A refund line does not match the original order.'));
            }
            $requested[$id] = ($requested[$id] ?? 0) + Money::fromMajor(ltrim((string) $line['quantity'], '-'), 3);
        }
        foreach ($requested as $id => $qtyMilli) {
            $sold = Money::fromMajor((string) $original->lines->firstWhere('id', $id)->quantity, 3);
            $refunded = Money::fromMajor(ltrim((string) ($alreadyRefunded[$id] ?? '0'), '-'), 3);
            if ($qtyMilli + $refunded > $sold) {
                throw new OrderRejected('refund_too_much', __('More is being refunded than was sold.'));
            }
        }
    }

    /**
     * @return array{rows: list<array{payment_method_id: int, amount: int, tendered: int, reference: ?string}>, change: int, credit: int, stored: list<array{type: PaymentType, reference: ?string, amount: int}>}
     */
    private function payments(array $input, array $allowedIds, int $total, bool $isRefund, ?int $customerId): array
    {
        $methods = $this->methods->all();
        $rows = [];
        $tendered = 0;
        $credit = 0;
        $stored = [];
        $cashIndex = null;
        $foreignIndex = null;
        foreach ($input as $payment) {
            $method = $methods[$payment['method_id']] ?? throw new OrderRejected('payment_method', __('Unknown payment method.'));
            if ($allowedIds && ! in_array($method->id, $allowedIds, true)) {
                throw new OrderRejected('payment_method', __('This payment method is not allowed on this register.'));
            }
            if ($method->type === PaymentType::Credit && ! $customerId) {
                throw new OrderRejected('credit_needs_customer', __('Choose a customer to sell on credit.'));
            }
            if ($method->type === PaymentType::Points && ! $customerId) {
                throw new OrderRejected('points_need_customer', __('Choose a customer to pay with points.'));
            }
            $amount = (int) $payment['amount'];
            $foreign = [];
            if ($method->type === PaymentType::Cash) {
                $cashIndex = count($rows);
            }
            if ($method->type === PaymentType::ForeignCash) {
                // Dollars handed over: the server works out their worth from the device's rate (the rate of the moment of sale).
                $spec = config('pos.foreign_currencies.'.$method->currency);
                $foreignAmount = (int) ($payment['foreign_amount'] ?? 0);
                $rate = (string) ($payment['rate'] ?? '');
                if (! $spec || $foreignAmount === 0 || ! is_numeric($rate) || (float) $rate <= 0) {
                    throw new OrderRejected('foreign_amount', __('A payment in another currency needs its amount and rate.'));
                }
                $amount = Money::convert($foreignAmount, $spec['decimals'], $rate);
                $foreign = ['currency' => $method->currency, 'foreign_amount' => $foreignAmount, 'rate' => $rate];
                $foreignIndex = count($rows);
            }
            $rows[] = ['payment_method_id' => $method->id, 'amount' => $amount, 'tendered' => $amount, 'reference' => $payment['reference'] ?? null] + $foreign;
            $tendered += $amount;
            if ($method->type === PaymentType::Credit) {
                $credit += $amount;
            }
            if (in_array($method->type, [PaymentType::Voucher, PaymentType::Points], true)) {
                $stored[] = ['type' => $method->type, 'reference' => $payment['reference'] ?? null, 'amount' => $amount];
            }
        }

        // Refunds pay money back: amounts and the total are negative.
        $short = $isRefund ? $tendered > $total : $tendered < $total;
        if ($short) {
            throw new OrderRejected('unpaid', __('The payments do not cover the total.'));
        }

        $change = abs($tendered - $total);
        if ($change > 0) {
            if (($cashIndex === null && $foreignIndex === null) || $isRefund) {
                throw new OrderRejected('overpaid', __('Only cash can be overpaid and given change.'));
            }
            if ($foreignIndex === null && $change > $rows[$cashIndex]['amount']) {
                throw new OrderRejected('overpaid', __('The change is more than the cash received.'));
            }
            if ($cashIndex === null) {
                // Paid in dollars, change in local cash: it leaves the drawer as a negative cash line.
                $cash = collect($methods)->first(fn ($m) => $m->type === PaymentType::Cash && $m->isActive)
                    ?? throw new OrderRejected('overpaid', __('Only cash can be overpaid and given change.'));
                $cashIndex = count($rows);
                $rows[] = ['payment_method_id' => $cash->id, 'amount' => 0, 'tendered' => 0, 'reference' => null];
            }
            $rows[$cashIndex]['amount'] -= $change; // the drawer keeps the net amount (less than zero when change came from it)
        }

        return ['rows' => $rows, 'change' => $change, 'credit' => $credit, 'stored' => $stored];
    }

    private function nextNumber(int $sessionId, string $sessionName): string
    {
        return sprintf('%s-%04d', $sessionName, Order::where('pos_session_id', $sessionId)->count() + 1);
    }
}

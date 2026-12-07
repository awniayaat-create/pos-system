<?php

namespace Modules\Purchasing\Services;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Contracts\StockOperations;
use Modules\Messaging\Contracts\MessageSender;
use Modules\Purchasing\Events\SupplierBillRecorded;
use Modules\Purchasing\Events\SupplierPaid;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Models\SupplierBill;

/** Purchase orders, receiving them into stock, and the bills we owe suppliers. */
class PurchaseBook
{
    public function __construct(private StockOperations $stock, private ProductCatalog $catalog) {}

    /**
     * @param  array{supplier_id: int, location_id?: ?int, expected_on?: ?string, note?: ?string, lines: list<array{product_id: int, quantity: string, unit_cost: int}>}  $data
     */
    public function save(?PurchaseOrder $order, array $data, int $userId): PurchaseOrder
    {
        if ($order && ! $order->isOpen()) {
            throw ValidationException::withMessages(['state' => __('This purchase order is closed.')]);
        }
        $this->checkSupplier((int) $data['supplier_id']);

        return DB::transaction(function () use ($order, $data, $userId) {
            $order ??= new PurchaseOrder(['number' => $this->nextNumber('PO', PurchaseOrder::class), 'state' => 'draft', 'user_id' => $userId]);
            $order->fill([
                'supplier_id' => (int) $data['supplier_id'],
                'location_id' => $data['location_id'] ?? null,
                'expected_on' => $data['expected_on'] ?? null,
                'note' => $data['note'] ?? null,
                'total' => $this->total($data['lines']),
            ])->save();
            $order->lines()->delete();
            foreach ($data['lines'] as $line) {
                $order->lines()->create(['product_id' => $line['product_id'], 'quantity' => $line['quantity'], 'unit_cost' => (int) $line['unit_cost']]);
            }

            return $order;
        });
    }

    /** Lines for every product at or below its reorder level, at its last cost. @return list<array<string, mixed>> */
    public function suggestions(): array
    {
        $needs = $this->stock->reorderNeeds();
        $products = $this->catalog->findMany(array_column($needs, 'product_id'));

        return array_values(array_filter(array_map(fn ($n) => isset($products[$n['product_id']]) ? [
            'product_id' => $n['product_id'], 'name' => $products[$n['product_id']]->name, 'uom' => $products[$n['product_id']]->uom,
            'on_hand' => $n['on_hand'], 'quantity' => $n['to_order'], 'unit_cost' => $products[$n['product_id']]->cost,
        ] : null, $needs)));
    }

    /** Marks the order sent and gives the WhatsApp message for the supplier. @return array{link: ?string, text: string} */
    public function send(PurchaseOrder $order, int $userId): array
    {
        if (! $order->isOpen()) {
            throw ValidationException::withMessages(['state' => __('This purchase order is closed.')]);
        }
        $supplier = collect($this->stock->suppliers())->firstWhere('id', $order->supplier_id);
        $products = $this->catalog->findMany($order->lines->pluck('product_id')->all());
        $text = __('Purchase order :number', ['number' => $order->number])."\n"
            .$order->lines->map(fn ($l) => '• '.($products[$l->product_id]?->name ?? '#'.$l->product_id).' × '.(float) $l->quantity.' '.__($products[$l->product_id]?->uom ?? 'unit'))->implode("\n")
            .($order->expected_on ? "\n".__('Needed by :date', ['date' => $order->expected_on->toDateString()]) : '');

        $sender = app(MessageSender::class);
        $text .= "\n— ".$sender->shop();
        $link = $sender->send($supplier['phone'] ?? null, $text, 'purchase_order', null, $userId, forceLink: true)['link'];
        $order->update(['state' => 'sent', 'sent_at' => $order->sent_at ?? now()]);
        Audit::log('purchase.sent', $order, ['number' => $order->number], $userId);

        return ['link' => $link, 'text' => $text];
    }

    /**
     * Goods arrived: they go on the shelf through a goods receipt, and the bill is written.
     *
     * @param  array<int, string>  $received  line id => quantity that came (missing = all of it)
     * @param  array<int, string>  $expiry  line id => expiry date of the lot that came
     */
    public function receive(PurchaseOrder $order, array $received, ?string $supplierReference, int $userId, array $expiry = []): SupplierBill
    {
        return DB::transaction(function () use ($order, $received, $supplierReference, $userId, $expiry) {
            $order = PurchaseOrder::whereKey($order->id)->lockForUpdate()->with('lines')->firstOrFail();
            if (! $order->isOpen()) {
                throw ValidationException::withMessages(['state' => __('This purchase order is closed.')]);
            }
            $lines = [];
            $total = 0;
            foreach ($order->lines as $line) {
                $qty = (string) ($received[$line->id] ?? $line->quantity);
                $milli = Money::fromMajor($qty, 3);
                if ($milli < 0) {
                    throw ValidationException::withMessages(['received' => __('Quantities cannot be negative.')]);
                }
                $line->update(['received_quantity' => $qty]);
                if ($milli > 0) {
                    $lines[] = ['product_id' => $line->product_id, 'quantity' => Money::toMajor($milli, 3), 'unit_cost' => $line->unit_cost,
                        'lot_code' => isset($expiry[$line->id]) ? $order->number : null, 'expires_on' => $expiry[$line->id] ?? null];
                    $total += Money::divRound($milli * $line->unit_cost, 1000);
                }
            }
            if (! $lines) {
                throw ValidationException::withMessages(['received' => __('Nothing arrived? Cancel the order instead.')]);
            }
            $receipt = $this->stock->receive($lines, $order->location_id, $order->supplier_id, $supplierReference ?: $order->number, $userId);
            $order->update(['state' => 'received', 'received_at' => now(), 'receipt_number' => $receipt]);
            $bill = $this->bill($order->supplier_id, $total, $supplierReference, $userId, $order->id);
            Audit::log('purchase.received', $order, ['receipt' => $receipt, 'bill' => $bill->number, 'total' => $total], $userId);

            return $bill;
        });
    }

    public function cancel(PurchaseOrder $order, int $userId): void
    {
        if (! $order->isOpen()) {
            throw ValidationException::withMessages(['state' => __('This purchase order is closed.')]);
        }
        $order->update(['state' => 'cancelled']);
        Audit::log('purchase.cancelled', $order, ['number' => $order->number], $userId);
    }

    /** A bill typed in by hand (rent of a freezer, a cash purchase) or written on receipt. */
    public function bill(int $supplierId, int $total, ?string $reference, int $userId, ?int $orderId = null, ?string $date = null, ?string $dueOn = null): SupplierBill
    {
        $this->checkSupplier($supplierId);
        $date ??= now(config('pos.timezone'))->toDateString();
        $days = max(0, (int) Setting::get('purchasing.payment_days', 30));

        $bill = SupplierBill::create([
            'number' => $this->nextNumber('BILL', SupplierBill::class), 'supplier_id' => $supplierId, 'purchase_order_id' => $orderId,
            'supplier_reference' => $reference ? mb_substr($reference, 0, 64) : null, 'total' => $total, 'bill_date' => $date,
            'due_on' => $dueOn ?? Carbon::parse($date)->addDays($days)->toDateString(),
            'state' => $total > 0 ? 'open' : 'paid', 'user_id' => $userId,
        ]);
        SupplierBillRecorded::dispatch($bill->id, $bill->number, $supplierId, $total, $date, $orderId !== null, $userId);

        return $bill;
    }

    public function pay(SupplierBill $bill, int $amount, string $method, ?string $reference, int $userId): SupplierBill
    {
        return DB::transaction(function () use ($bill, $amount, $method, $reference, $userId) {
            $bill = SupplierBill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if ($amount <= 0 || $amount > $bill->balance()) {
                throw ValidationException::withMessages(['amount' => __('Pay between 1 and what is left on the bill.')]);
            }
            $payment = $bill->payments()->create(['amount' => $amount, 'method' => $method, 'reference' => $reference, 'paid_on' => now(config('pos.timezone'))->toDateString(), 'user_id' => $userId]);
            SupplierPaid::dispatch($payment->id, $bill->number, $bill->supplier_id, $amount, $method, $payment->paid_on->toDateString(), $userId);
            $bill->paid += $amount;
            $bill->state = $bill->balance() === 0 ? 'paid' : 'open';
            $bill->save();
            Audit::log('payable.paid', $bill, ['amount' => $amount, 'method' => $method], $userId);

            return $bill;
        });
    }

    /** @return array{owed: int, overdue: int, due_week: int} */
    public function payables(): array
    {
        $today = now(config('pos.timezone'))->toDateString();
        $open = SupplierBill::open();

        return [
            'owed' => (int) (clone $open)->sum(DB::raw('total - paid')),
            'overdue' => (int) (clone $open)->where('due_on', '<', $today)->sum(DB::raw('total - paid')),
            'due_week' => (int) (clone $open)->whereBetween('due_on', [$today, now(config('pos.timezone'))->addDays(7)->toDateString()])->sum(DB::raw('total - paid')),
        ];
    }

    /** @param list<array{quantity: string, unit_cost: int|string}> $lines */
    private function total(array $lines): int
    {
        return array_sum(array_map(fn ($l) => Money::divRound(Money::fromMajor((string) $l['quantity'], 3) * (int) $l['unit_cost'], 1000), $lines));
    }

    private function checkSupplier(int $id): void
    {
        if (! collect($this->stock->suppliers())->firstWhere('id', $id)) {
            throw ValidationException::withMessages(['supplier_id' => __('Choose an active supplier.')]);
        }
    }

    /** @param class-string<Model> $model */
    private function nextNumber(string $prefix, string $model): string
    {
        $last = $model::lockForUpdate()->count();

        return sprintf('%s/%05d', $prefix, $last + 1);
    }
}

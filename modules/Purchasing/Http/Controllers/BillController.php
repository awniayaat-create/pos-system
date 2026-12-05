<?php

namespace Modules\Purchasing\Http\Controllers;

use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Inventory\Contracts\StockOperations;
use Modules\Purchasing\Models\SupplierBill;
use Modules\Purchasing\Services\PurchaseBook;

/** What we owe suppliers, and paying it. */
class BillController extends Controller
{
    public function __construct(private PurchaseBook $book, private StockOperations $stock) {}

    public function index(Request $request): Response
    {
        $suppliers = collect($this->stock->suppliers())->keyBy('id');
        $state = $request->string('state')->toString() ?: 'open';
        $today = now(config('pos.timezone'))->toDateString();
        $bills = SupplierBill::with(['order:id,number', 'payments.user:id,name'])
            ->when($state !== 'all', fn ($q) => $q->where('state', $state))
            ->when($request->integer('supplier'), fn ($q, $s) => $q->where('supplier_id', $s))
            ->orderBy($state === 'open' ? 'due_on' : 'id', $state === 'open' ? 'asc' : 'desc')
            ->paginate(30)->withQueryString()
            ->through(fn (SupplierBill $b) => [
                'id' => $b->id, 'number' => $b->number, 'supplier' => $suppliers[$b->supplier_id]['name'] ?? '#'.$b->supplier_id, 'supplier_id' => $b->supplier_id,
                'order' => $b->order ? ['id' => $b->order->id, 'number' => $b->order->number] : null, 'reference' => $b->supplier_reference,
                'total' => $b->total, 'paid' => $b->paid, 'balance' => $b->balance(), 'state' => $b->state,
                'bill_date' => $b->bill_date->toDateString(), 'due_on' => $b->due_on->toDateString(), 'overdue' => $b->state === 'open' && $b->due_on->toDateString() < $today,
                'payments' => $b->payments->map(fn ($p) => ['amount' => $p->amount, 'method' => $p->method, 'reference' => $p->reference, 'paid_on' => $p->paid_on->toDateString(), 'user' => $p->user?->name]),
            ]);

        return Inertia::render('Purchasing::Bills/Index', [
            'bills' => $bills,
            'filters' => ['state' => $state, 'supplier' => $request->integer('supplier') ?: null],
            'totals' => $this->book->payables(),
            'suppliers' => $suppliers->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer'],
            'total' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'supplier_reference' => ['nullable', 'string', 'max:64'],
            'bill_date' => ['required', 'date'],
            'due_on' => ['required', 'date', 'after_or_equal:bill_date'],
        ]);
        $bill = $this->book->bill((int) $data['supplier_id'], Money::fromMajor((string) $data['total']), $data['supplier_reference'] ?? null, $request->user()->id,
            date: $data['bill_date'], dueOn: $data['due_on']);

        return back()->with('success', __('Bill :number saved.', ['number' => $bill->number]));
    }

    public function pay(Request $request, SupplierBill $bill): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'method' => ['required', 'in:cash,bank,wallet'],
            'reference' => ['nullable', 'string', 'max:64'],
        ]);
        $bill = $this->book->pay($bill, Money::fromMajor((string) $data['amount']), $data['method'], $data['reference'] ?? null, $request->user()->id);

        return back()->with('success', $bill->state === 'paid' ? __('Bill paid in full.') : __('Payment recorded.'));
    }
}

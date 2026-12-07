<?php

namespace Modules\Purchasing\Http\Controllers;

use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Contracts\StockOperations;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Services\PurchaseBook;

class PurchaseOrderController extends Controller
{
    public function __construct(private PurchaseBook $book, private StockOperations $stock, private ProductCatalog $catalog) {}

    public function index(Request $request): Response
    {
        $suppliers = collect($this->stock->suppliers())->keyBy('id');
        $orders = PurchaseOrder::query()
            ->when($request->string('state')->toString(), fn ($q, $s) => $q->where('state', $s))
            ->latest('id')->paginate(30)->withQueryString()
            ->through(fn (PurchaseOrder $o) => [
                'id' => $o->id, 'number' => $o->number, 'state' => $o->state, 'supplier' => $suppliers[$o->supplier_id]['name'] ?? '#'.$o->supplier_id,
                'total' => $o->total, 'expected_on' => $o->expected_on?->toDateString(), 'created_at' => $o->created_at->toIso8601String(),
            ]);

        return Inertia::render('Purchasing::Orders/Index', [
            'orders' => $orders,
            'filters' => ['state' => $request->string('state')->toString() ?: null],
            'suggested' => count($this->stock->reorderNeeds()),
        ]);
    }

    public function create(Request $request): Response
    {
        $lines = $request->boolean('suggest') ? $this->book->suggestions() : [];

        return $this->form(new PurchaseOrder(['state' => 'draft']), array_map(fn ($l) => [...$l, 'unit_cost' => Money::toMajor($l['unit_cost'])], $lines));
    }

    public function show(PurchaseOrder $order): Response
    {
        $order->load('lines', 'bill');
        $products = $this->catalog->findMany($order->lines->pluck('product_id')->all());

        return $this->form($order, $order->lines->map(fn ($l) => [
            'id' => $l->id, 'product_id' => $l->product_id, 'name' => $products[$l->product_id]?->name ?? '#'.$l->product_id, 'uom' => $products[$l->product_id]?->uom ?? 'unit',
            'quantity' => (string) (float) $l->quantity, 'received_quantity' => (string) (float) $l->received_quantity, 'unit_cost' => Money::toMajor($l->unit_cost),
        ])->all());
    }

    public function store(Request $request): RedirectResponse
    {
        $order = $this->book->save(null, $this->validated($request), $request->user()->id);

        return to_route('admin.purchases.show', $order)->with('success', __('Purchase order :number saved.', ['number' => $order->number]));
    }

    public function update(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $this->book->save($order, $this->validated($request), $request->user()->id);

        return back()->with('success', __('Saved.'));
    }

    public function send(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $sent = $this->book->send($order->load('lines'), $request->user()->id);

        return back()->with('success', __('Marked as sent.'))->with('whatsapp', $sent['link']);
    }

    public function receive(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'received' => ['array'],
            'received.*' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'supplier_reference' => ['nullable', 'string', 'max:64'],
            'expiry' => ['array'],
            'expiry.*' => ['nullable', 'date'],
        ]);
        $received = array_filter($data['received'] ?? [], fn ($q) => $q !== null && $q !== '');
        $bill = $this->book->receive($order, array_map('strval', $received), $data['supplier_reference'] ?? null, $request->user()->id,
            array_filter($data['expiry'] ?? []));

        return back()->with('success', __('Goods are on the shelf. Bill :number is waiting to be paid.', ['number' => $bill->number]));
    }

    public function cancel(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $this->book->cancel($order, $request->user()->id);

        return back()->with('success', __('Purchase order cancelled.'));
    }

    public function products(Request $request): JsonResponse
    {
        $page = $this->catalog->paginate($request->string('q')->toString() ?: null, null, 20, stockableOnly: true);

        return response()->json(collect($page->items())->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'uom' => $p->uom, 'cost' => $p->cost])->values());
    }

    /** @param list<array<string, mixed>> $lines */
    private function form(PurchaseOrder $order, array $lines): Response
    {
        return Inertia::render('Purchasing::Orders/Form', [
            'order' => [
                'id' => $order->id, 'number' => $order->number, 'state' => $order->state, 'supplier_id' => $order->supplier_id, 'location_id' => $order->location_id,
                'expected_on' => $order->expected_on?->toDateString(), 'note' => $order->note, 'total' => $order->total,
                'receipt_number' => $order->receipt_number, 'sent_at' => $order->sent_at?->toIso8601String(), 'received_at' => $order->received_at?->toIso8601String(),
                'bill' => $order->bill ? ['id' => $order->bill->id, 'number' => $order->bill->number, 'balance' => $order->bill->balance(), 'due_on' => $order->bill->due_on->toDateString()] : null,
            ],
            'lines' => $lines,
            'suppliers' => $this->stock->suppliers(),
            'shelves' => $this->stock->shelves(),
            'whatsapp' => session('whatsapp'),
            // Price labels for the goods (the Labels module, when it is on).
            'labelsUrl' => $order->id && Route::has('admin.labels.index') && request()->user()?->hasPermission('labels.print')
                ? route('admin.labels.index', ['source' => 'purchase', 'id' => $order->id]) : null,
        ]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer'],
            'location_id' => ['nullable', 'integer'],
            'expected_on' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:300'],
            'lines.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'lines.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:100000000'],
        ]);
        $data['lines'] = array_map(fn ($l) => ['product_id' => (int) $l['product_id'], 'quantity' => (string) $l['quantity'], 'unit_cost' => Money::fromMajor((string) $l['unit_cost'])], $data['lines']);

        return $data;
    }
}

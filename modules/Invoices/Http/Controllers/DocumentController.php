<?php

namespace Modules\Invoices\Http\Controllers;

use App\Core\Money\Money;
use App\Core\Zatca\ZatcaQr;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Invoices\Actions\ConvertQuote;
use Modules\Invoices\Actions\PostInvoice;
use Modules\Invoices\Actions\RecordInvoicePayment;
use Modules\Invoices\Actions\SaveDocument;
use Modules\Invoices\Models\SalesDocument;
use Modules\Payments\Contracts\PaymentMethods;

/** Quotations and customer invoices: drafts, sending, posting, payments and an A4 print. */
class DocumentController extends Controller
{
    public function __construct(private CustomerDirectory $customers) {}

    public function index(Request $request): Response
    {
        $kind = in_array($request->query('kind'), ['quote', 'invoice'], true) ? $request->query('kind') : 'invoice';
        $status = $request->query('status');
        $q = trim((string) $request->query('q', ''));
        $ids = $q !== '' ? array_map(fn ($c) => $c->id, $this->customers->search($q, 50)) : [];

        $docs = SalesDocument::where('kind', $kind)->when($status, fn ($w) => $w->where('status', $status))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('number', 'like', "%{$q}%")->orWhereIn('customer_id', $ids)))
            ->orderByDesc('id')->paginate(30)->withQueryString();
        $names = $this->names($docs->pluck('customer_id')->all());
        $today = now(config('pos.timezone', 'UTC'))->toDateString();
        $open = SalesDocument::where('kind', 'invoice')->where('status', 'posted');

        return Inertia::render('Invoices::Index', [
            'docs' => $docs->through(fn (SalesDocument $d) => $this->row($d, $names)),
            'filters' => ['kind' => $kind, 'status' => $status, 'q' => $q],
            'summary' => [
                'owed' => (int) (clone $open)->sum('total') - (int) (clone $open)->sum('paid'),
                'overdue' => (int) (clone $open)->where('due_date', '<', $today)->get()->sum(fn ($d) => $d->balance()),
                'quotes_open' => SalesDocument::where('kind', 'quote')->whereIn('status', ['draft', 'sent', 'accepted'])->count(),
            ],
        ]);
    }

    public function create(Request $request, ProductCatalog $catalog): Response
    {
        $kind = $request->query('kind') === 'quote' ? 'quote' : 'invoice';

        return $this->form(new SalesDocument(['kind' => $kind, 'issue_date' => now(config('pos.timezone', 'UTC'))->toDateString()]), $catalog);
    }

    public function store(Request $request, SaveDocument $save): RedirectResponse
    {
        $data = $this->validated($request);
        $doc = $save(null, $data['kind'], $data, $request->user()->id);

        return redirect()->route('admin.invoices.show', $doc)->with('success', __('Saved.'));
    }

    public function edit(SalesDocument $doc, ProductCatalog $catalog): Response
    {
        abort_unless($doc->editable(), 403);

        return $this->form($doc->load('lines'), $catalog);
    }

    public function update(Request $request, SalesDocument $doc, SaveDocument $save): RedirectResponse
    {
        $save($doc, $doc->kind, $this->validated($request), $request->user()->id);

        return redirect()->route('admin.invoices.show', $doc)->with('success', __('Saved.'));
    }

    public function show(SalesDocument $doc, PaymentMethods $methods): Response
    {
        return Inertia::render('Invoices::Show', [
            'doc' => $this->full($doc),
            'methods' => array_values(array_map(fn ($m) => ['id' => $m->id, 'name' => $m->name], array_filter($methods->active(), fn ($m) => $m->type->value !== 'credit'))),
        ]);
    }

    public function print(SalesDocument $doc): Response
    {
        $full = $this->full($doc);
        $company = ['name' => Setting::get('company.name'), 'address' => Setting::get('company.address'), 'phone' => Setting::get('company.phone'), 'tax_id' => Setting::get('company.tax_id')];
        $qr = ! $doc->isQuote() && $doc->number && Setting::get('receipts.zatca_qr', false)
            ? ZatcaQr::encode((string) $company['name'], (string) $company['tax_id'], ($doc->posted_at ?? now())->utc(), $doc->total, $doc->tax, (int) config('pos.currency_decimals', 0))
            : null;

        return Inertia::render('Invoices::Print', ['doc' => $full, 'company' => $company, 'zatca' => $qr]);
    }

    public function status(Request $request, SalesDocument $doc, ConvertQuote $quotes): RedirectResponse
    {
        $quotes->status($doc, $request->validate(['status' => ['required', Rule::in(['sent', 'accepted', 'declined'])]])['status'], $request->user()->id);

        return back()->with('success', __('Saved.'));
    }

    public function convert(Request $request, SalesDocument $doc, ConvertQuote $convert): RedirectResponse
    {
        $invoice = $convert($doc->load('lines'), $request->user()->id);

        return redirect()->route('admin.invoices.show', $invoice)->with('success', __('Invoice draft made from the quotation.'));
    }

    public function post(Request $request, SalesDocument $doc, PostInvoice $post): RedirectResponse
    {
        $post($doc, $request->user()->id);

        return back()->with('success', __('Invoice posted.'));
    }

    public function pay(Request $request, SalesDocument $doc, RecordInvoicePayment $pay): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method_id' => ['required', 'integer'],
            'reference' => ['nullable', 'string', 'max:64'],
            'paid_on' => ['nullable', 'date'],
        ]);
        $pay($doc, Money::fromMajor((string) $data['amount']), (int) $data['payment_method_id'], $data['reference'] ?? null,
            $data['paid_on'] ?? now(config('pos.timezone', 'UTC'))->toDateString(), $request->user()->id);

        return back()->with('success', __('Payment recorded.'));
    }

    public function destroy(SalesDocument $doc): RedirectResponse
    {
        abort_unless($doc->status === 'draft', 403);
        $kind = $doc->kind;
        $doc->delete();

        return redirect()->route('admin.invoices.index', ['kind' => $kind])->with('success', __('Deleted.'));
    }

    public function customers(Request $request): JsonResponse
    {
        return response()->json(array_map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone],
            $this->customers->search(trim((string) $request->query('q', '')), 15)));
    }

    private function form(SalesDocument $doc, ProductCatalog $catalog): Response
    {
        $products = array_map(fn ($p) => [
            'id' => $p['id'], 'name' => $p['name'], 'price' => $p['price'], 'sku' => $p['sku'] ?? null,
            'tax_percent' => array_sum(array_map(fn ($t) => $t['type'] === 'percent' && ! $t['price_include'] ? (float) $t['amount'] : 0, $p['taxes'] ?? [])),
        ], $catalog->posCatalog()['products']);

        return Inertia::render('Invoices::Form', [
            'doc' => $doc->exists ? $this->full($doc) : ['id' => null, 'kind' => $doc->kind, 'issue_date' => $doc->issue_date, 'due_date' => null, 'notes' => null, 'customer' => null, 'lines' => []],
            'products' => $products,
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'kind' => ['sometimes', Rule::in(['quote', 'invoice'])],
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'issue_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:issue_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.description' => ['required', 'string', 'max:200'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]) + ['kind' => 'invoice'];
    }

    private function names(array $ids): array
    {
        return collect($this->customers->findMany(array_values(array_unique($ids))))->mapWithKeys(fn ($c) => [$c->id => $c->name])->all();
    }

    private function row(SalesDocument $d, array $names): array
    {
        $today = now(config('pos.timezone', 'UTC'))->toDateString();

        return [
            'id' => $d->id, 'kind' => $d->kind, 'number' => $d->number, 'status' => $d->status, 'customer' => $names[$d->customer_id] ?? '#'.$d->customer_id,
            'issue_date' => $d->issue_date, 'due_date' => $d->due_date, 'total' => $d->total, 'paid' => $d->paid, 'balance' => $d->balance(),
            'overdue' => $d->status === 'posted' && $d->due_date && $d->due_date < $today,
        ];
    }

    private function full(SalesDocument $doc): array
    {
        $doc->loadMissing(['lines', 'payments']);
        $customer = $this->customers->findMany([$doc->customer_id])[$doc->customer_id] ?? null;

        return array_merge($this->row($doc, [$doc->customer_id => $customer?->name]), [
            'customer' => $customer ? ['id' => $customer->id, 'name' => $customer->name, 'phone' => $customer->phone] : null,
            'subtotal' => $doc->subtotal, 'discount' => $doc->discount, 'tax' => $doc->tax, 'notes' => $doc->notes, 'editable' => $doc->editable(),
            'quote_id' => $doc->quote_id, 'posted_at' => $doc->posted_at?->toIso8601String(),
            'lines' => $doc->lines->map(fn ($l) => [
                'product_id' => $l->product_id, 'description' => $l->description, 'quantity' => (string) (float) $l->quantity, 'unit_price' => $l->unit_price,
                'discount_percent' => (string) (float) $l->discount_percent, 'tax_percent' => (string) (float) $l->tax_percent,
                'subtotal' => $l->subtotal, 'tax' => $l->tax, 'total' => $l->total,
            ])->all(),
            'payments' => $doc->payments->map(fn ($p) => ['id' => $p->id, 'amount' => $p->amount, 'paid_on' => $p->paid_on->toDateString(), 'reference' => $p->reference])->all(),
        ]);
    }
}

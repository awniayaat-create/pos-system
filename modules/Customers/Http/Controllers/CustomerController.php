<?php

namespace Modules\Customers\Http\Controllers;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Customers\Actions\AdjustBalance;
use Modules\Customers\Actions\ReceivePayment;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\LedgerEntry;
use Modules\Payments\Contracts\PaymentMethods;
use Modules\Payments\Enums\PaymentType;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Customers in the back office: list, edit, statement, payments and adjustments. */
class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        return Inertia::render('Customers::Customers/Index', [
            'customers' => Customer::query()
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")))
                ->when($request->boolean('debtors'), fn ($q) => $q->where('balance', '>', 0))
                ->orderByDesc($request->boolean('debtors') ? 'balance' : 'id')
                ->paginate(30)
                ->withQueryString(),
            'filters' => ['search' => $search, 'debtors' => $request->boolean('debtors')],
            'totals' => ['receivable' => (int) Customer::where('balance', '>', 0)->sum('balance'), 'debtors' => Customer::where('balance', '>', 0)->count()],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $customer = Customer::create($this->validated($request));
        Audit::log('customer.created', $customer);

        return redirect()->route('admin.customers.show', $customer)->with('success', __('Customer saved.'));
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $data = $this->validated($request, $customer);
        if (($data['credit_limit'] ?? 0) !== $customer->credit_limit || ($data['allow_credit'] ?? false) !== $customer->allow_credit) {
            Audit::log('customer.credit_changed', $customer, ['from' => [$customer->allow_credit, $customer->credit_limit], 'to' => [$data['allow_credit'] ?? false, $data['credit_limit'] ?? 0]]);
        }
        $customer->update($data);

        return back()->with('success', __('Customer saved.'));
    }

    public function show(Request $request, Customer $customer, PaymentMethods $methods): Response
    {
        [$from, $to] = $this->period($request);

        return Inertia::render('Customers::Customers/Show', [
            'customer' => $customer,
            'opening' => $from ? (int) LedgerEntry::where('customer_id', $customer->id)->where('created_at', '<', $from)->sum('amount') : 0,
            'entries' => LedgerEntry::with('user:id,name')
                ->where('customer_id', $customer->id)
                ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
                ->when($to, fn ($q) => $q->where('created_at', '<=', $to))
                ->orderByDesc('id')
                ->paginate(50)
                ->withQueryString(),
            'filters' => ['from' => $request->query('from'), 'to' => $request->query('to')],
            'paymentMethods' => array_values(array_map(fn ($m) => $m->toArray(), array_filter($methods->active(), fn ($m) => $m->type !== PaymentType::Credit))),
            'creditAvailable' => $customer->creditAvailable(),
        ]);
    }

    /** The statement as a CSV file (opens in Excel). */
    public function export(Request $request, Customer $customer): StreamedResponse
    {
        [$from, $to] = $this->period($request);
        $rows = LedgerEntry::where('customer_id', $customer->id)
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to))
            ->orderBy('id')->cursor();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads Arabic
            fputcsv($out, [__('Date'), __('Type'), __('Reference'), __('Note'), __('Amount'), __('Balance')]);
            foreach ($rows as $e) {
                fputcsv($out, [$e->created_at->format('Y-m-d H:i'), __(ucfirst($e->type)), $e->reference, $e->note, Money::toMajor($e->amount), Money::toMajor($e->balance_after)]);
            }
            fclose($out);
        }, 'statement-'.$customer->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function payment(Request $request, Customer $customer, ReceivePayment $receive): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d+(\.\d+)?$/'],
            'method_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $receive($customer, $request->user(), Money::fromMajor($data['amount']), (int) $data['method_id'], null, null, $data['note'] ?? null);

        return back()->with('success', __('Payment recorded.'));
    }

    public function adjust(Request $request, Customer $customer, AdjustBalance $adjust): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'regex:/^-?\d+(\.\d+)?$/', 'not_regex:/^-?0+(\.0+)?$/'],
            'note' => ['required', 'string', 'max:255'],
        ]);
        $amount = str_starts_with($data['amount'], '-') ? -Money::fromMajor(ltrim($data['amount'], '-')) : Money::fromMajor($data['amount']);
        $adjust($customer, $request->user(), $amount, $data['note']);

        return back()->with('success', __('Balance adjusted.'));
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        abort_if($customer->balance !== 0, 422, __('Settle the balance before deleting this customer.'));
        $customer->delete();
        Audit::log('customer.deleted', $customer);

        return redirect()->route('admin.customers.index')->with('success', __('Customer deleted.'));
    }

    private function validated(Request $request, ?Customer $customer = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:60'],
            'allow_credit' => ['boolean'],
            'credit_limit' => ['nullable', 'regex:/^\d+(\.\d+)?$/'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ]);
        $data['credit_limit'] = Money::fromMajor($data['credit_limit'] ?? '0');
        $data['allow_credit'] = (bool) ($data['allow_credit'] ?? false);

        return $data;
    }

    /** @return array{0: ?Carbon, 1: ?Carbon} */
    private function period(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return [
            $request->date('from')?->startOfDay(),
            $request->date('to')?->endOfDay(),
        ];
    }
}

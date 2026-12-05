<?php

namespace Modules\Messaging\Http\Controllers;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Customers\Contracts\CustomerStatements;
use Modules\Messaging\Services\Messenger;
use Modules\Orders\Contracts\OrderReceipts;

/** The pages a customer opens from WhatsApp: no login. */
class PublicController extends Controller
{
    public function receipt(string $uuid, OrderReceipts $receipts, Messenger $messenger): Response
    {
        abort_unless(preg_match('/^[0-9a-f-]{36}$/i', $uuid), 404);
        $order = $receipts->byUuid($uuid);

        return Inertia::render('Messaging::PublicReceipt', [
            'shop' => $messenger->shop(),
            // Sent from the till before it reached the server (offline): the page says so and asks to try later.
            'receipt' => $order ? [
                'number' => $order['number'], 'ordered_at' => $order['ordered_at'], 'is_refund' => $order['is_refund'],
                'lines' => array_map(fn ($l) => array_intersect_key($l, array_flip(['name', 'quantity', 'unit_price', 'discount', 'total', 'options'])), $order['lines']),
                'subtotal' => $order['subtotal'], 'tax' => $order['tax'], 'discount' => $order['discount'], 'total' => $order['total'],
                'change' => $order['change'], // A negative cash line is the change given back for dollars: the change line says it.
                'payments' => array_values(array_map(fn ($p) => ['name' => $p['name'] ?? '', 'amount' => $p['amount'], 'currency' => $p['currency'] ?? null, 'foreign_amount' => $p['foreign_amount'] ?? null],
                    array_filter($order['payments'] ?? [], fn ($p) => $order['is_refund'] || $p['amount'] > 0))),
            ] : null,
        ]);
    }

    public function statement(int $customer, CustomerDirectory $customers, CustomerStatements $statements, Messenger $messenger): Response
    {
        $data = $customers->findMany([$customer])[$customer] ?? abort(404);

        return Inertia::render('Messaging::PublicStatement', [
            'shop' => $messenger->shop(),
            'customer' => ['name' => $data->name, 'balance' => $data->balance],
            'entries' => $statements->entries($customer, 50),
        ]);
    }
}

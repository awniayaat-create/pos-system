<?php

namespace Modules\Messaging\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Customers\Contracts\CustomerStatements;
use Modules\Customers\Data\CustomerData;
use Modules\Messaging\Services\Messenger;
use Modules\Messaging\Support\MessagingSettings;
use Modules\Messaging\Support\WhatsApp;

/** Customers who owe money, with a WhatsApp reminder for each. */
class DebtorsController extends Controller
{
    public function index(CustomerStatements $statements, Messenger $messenger): Response
    {
        $debtors = $statements->debtors();
        $last = $messenger->lastReminders(array_map(fn (CustomerData $c) => $c->id, $debtors));

        return Inertia::render('Messaging::Debtors', [
            'debtors' => array_map(fn (CustomerData $c) => [
                'id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'balance' => $c->balance,
                'can_message' => WhatsApp::normalize($c->phone) !== null,
                'reminded_at' => isset($last[$c->id]) ? Carbon::parse($last[$c->id])->toIso8601String() : null,
            ], $debtors),
            'total' => array_sum(array_map(fn (CustomerData $c) => $c->balance, $debtors)),
            'cloud' => MessagingSettings::current()->cloud(),
        ]);
    }

    public function remind(Request $request, int $customer, CustomerDirectory $customers, Messenger $messenger): JsonResponse
    {
        $data = $customers->findMany([$customer])[$customer] ?? abort(404);

        return response()->json($messenger->remindDebt($data, $request->user()->id, forceLink: $request->boolean('link')));
    }

    public function remindAll(Request $request, CustomerStatements $statements, Messenger $messenger): JsonResponse
    {
        abort_unless(MessagingSettings::current()->cloud(), 422, __('Sending to everyone needs the WhatsApp Cloud API.'));
        $sent = 0;
        $failed = 0;
        foreach ($statements->debtors() as $debtor) {
            if (WhatsApp::normalize($debtor->phone)) {
                $messenger->remindDebt($debtor, $request->user()->id)['ok'] ? $sent++ : $failed++;
            }
        }

        return response()->json(['sent' => $sent, 'failed' => $failed]);
    }
}

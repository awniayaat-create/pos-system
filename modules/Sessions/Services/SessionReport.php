<?php

namespace Modules\Sessions\Services;

use Modules\Payments\Contracts\PaymentMethods;
use Modules\Sessions\Contracts\SessionSalesProvider;
use Modules\Sessions\Models\Device;
use Modules\Sessions\Models\PosSession;

/**
 * The X report (any time) and the Z report (at closing): sales, refunds,
 * taxes, every payment method, and the cash the drawer should hold.
 */
class SessionReport
{
    public function __construct(private SessionSalesProvider $sales, private PaymentMethods $methods) {}

    public function build(PosSession $session): array
    {
        $sales = $this->sales->forSession($session->id);
        $methods = $this->methods->all();

        $cashIn = (int) $session->cashMoves()->where('type', 'in')->sum('amount');
        $cashOut = (int) $session->cashMoves()->where('type', 'out')->sum('amount');
        $cashPayments = 0;
        $payments = [];
        foreach ($sales->payments as $methodId => $amount) {
            $method = $methods[$methodId] ?? null;
            if ($method?->type->countsInDrawer()) {
                $cashPayments += $amount;
            }
            $payments[] = ['method_id' => $methodId, 'name' => $method?->name ?? '#'.$methodId, 'type' => $method?->type->value, 'amount' => $amount]
                + (isset($sales->foreign[$methodId]) ? ['currency' => $method?->currency, 'foreign_amount' => $sales->foreign[$methodId]] : []);
        }

        return [
            'session' => [
                'id' => $session->id,
                'name' => $session->name(),
                'register' => $session->config->name,
                'state' => $session->state,
                'opened_at' => $session->opened_at?->toIso8601String(),
                'closed_at' => $session->closed_at?->toIso8601String(),
                'opened_by' => $session->opener?->name,
                'closed_by' => $session->closer?->name,
            ],
            'sales' => $sales->toArray(),
            'payments' => $payments,
            'cash' => [
                'opening' => $session->opening_cash,
                'payments' => $cashPayments,
                'in' => $cashIn,
                'out' => $cashOut,
                'expected' => $session->opening_cash + $cashPayments + $cashIn - $cashOut,
                'counted' => $session->closing_cash_counted,
                'difference' => $session->difference,
                'difference_reason' => $session->difference_reason,
            ],
            'moves' => $session->cashMoves()->with('user:id,name')->latest('id')->get()
                ->map(fn ($m) => ['type' => $m->type, 'amount' => $m->amount, 'reason' => $m->reason, 'user' => $m->user?->name, 'at' => $m->created_at->toIso8601String()])->all(),
            'pending_orders' => $sales->pendingOrders,
            'devices' => Device::where('pos_session_id', $session->id)->with('user:id,name')->orderByDesc('last_seen_at')->get()
                ->map(fn (Device $d) => ['name' => $d->name, 'uuid' => $d->uuid, 'user' => $d->user?->name, 'pending' => $d->pending, 'last_seen_at' => $d->last_seen_at?->toIso8601String()])->all(),
        ];
    }
}

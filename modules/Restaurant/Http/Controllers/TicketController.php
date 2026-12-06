<?php

namespace Modules\Restaurant\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Pricing\Contracts\PriceCalculator;
use Modules\Pricing\Data\PriceLine;
use Modules\Restaurant\Actions\CancelTicket;
use Modules\Restaurant\Actions\MergeTickets;
use Modules\Restaurant\Actions\MoveTicket;
use Modules\Restaurant\Actions\SaveTicket;
use Modules\Restaurant\Actions\SplitTicket;
use Modules\Restaurant\Models\Ticket;
use Modules\Restaurant\Services\RestaurantCatalog;
use Modules\Restaurant\Support\TicketProblem;

/** Table bills for the cashier screen and the waiter app (web session or Sanctum token). */
class TicketController extends Controller
{
    /** The floor plan's live state: open bills of a register. */
    public function floor(int $config, RestaurantCatalog $catalog): JsonResponse
    {
        return response()->json(['tickets' => $catalog->openTickets($config), 'at' => now()->toIso8601String()]);
    }

    public function show(string $uuid): JsonResponse
    {
        $ticket = Ticket::with('diningTable')->where('uuid', $uuid)->firstOrFail();

        return response()->json(['ticket' => $ticket->toPos()]);
    }

    public function save(Request $request, string $uuid, SaveTicket $save): JsonResponse
    {
        $data = $request->validate([
            'config_id' => ['required', 'integer'],
            'table_id' => ['nullable', 'integer'],
            'label' => ['nullable', 'string', 'max:60'],
            'guests' => ['nullable', 'integer', 'min:0', 'max:500'],
            'total' => ['nullable', 'integer'],
            'version' => ['nullable', 'integer'],
            'approval_token' => ['nullable', 'string'],
            'send' => ['boolean'],
            'lines' => ['present', 'array', 'max:300'],
            'lines.*.key' => ['required', 'string', 'max:64'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.name' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0'],
            'lines.*.unit_price' => ['required', 'integer'],
            'lines.*.options' => ['nullable', 'array'],
            'lines.*.options.*.id' => ['required', 'integer'],
            'lines.*.options.*.name' => ['required', 'string'],
            'lines.*.options.*.price' => ['required', 'integer'],
            'lines.*.note' => ['nullable', 'string', 'max:255'],
            'lines.*.discount_percent' => ['nullable', 'numeric'],
            'lines.*.course' => ['nullable', 'integer', 'min:1', 'max:9'],
        ]);

        // Apps that do not price the bill themselves (the phone app) leave the total to the server.
        $data['total'] ??= $this->priced($data['lines']);

        return $this->attempt(function () use ($save, $uuid, $data, $request) {
            $result = $save($uuid, $data, $request->user(), (bool) ($data['send'] ?? false));

            return ['ticket' => $result['ticket']->load('diningTable')->toPos(), 'kitchen' => $result['kitchen']];
        });
    }

    public function move(Request $request, string $uuid, MoveTicket $move): JsonResponse
    {
        $data = $request->validate(['table_id' => ['nullable', 'integer']]);

        return $this->attempt(fn () => ['ticket' => $move($this->ticket($uuid), $data['table_id'] ?? null, $request->user())->load('diningTable')->toPos()]);
    }

    public function merge(Request $request, string $uuid, MergeTickets $merge): JsonResponse
    {
        $data = $request->validate(['into' => ['required', 'string']]);

        return $this->attempt(fn () => ['ticket' => $merge($this->ticket($uuid), $this->ticket($data['into']), $request->user())->load('diningTable')->toPos()]);
    }

    public function split(Request $request, string $uuid, SplitTicket $split): JsonResponse
    {
        $data = $request->validate(['take' => ['required', 'array'], 'take.*' => ['numeric', 'min:0'], 'moved_total' => ['required', 'integer']]);

        return $this->attempt(function () use ($split, $uuid, $data, $request) {
            $new = $split($this->ticket($uuid), array_map('strval', $data['take']), (int) $data['moved_total'], $request->user());

            return ['ticket' => $this->ticket($uuid)->load('diningTable')->toPos(), 'new' => $new->load('diningTable')->toPos()];
        });
    }

    public function cancel(Request $request, string $uuid, CancelTicket $cancel): JsonResponse
    {
        $data = $request->validate(['approval_token' => ['nullable', 'string']]);

        return $this->attempt(fn () => ['kitchen' => $cancel($this->ticket($uuid), $request->user(), $data['approval_token'] ?? null)]);
    }

    private function priced(array $lines): int
    {
        $products = app(ProductCatalog::class)->findMany(array_map(fn ($l) => (int) $l['product_id'], $lines));
        $priceLines = array_map(fn ($l) => new PriceLine(
            (int) $l['unit_price'],
            (string) $l['quantity'],
            array_map(fn ($t) => $t->toArray(), ($products[(int) $l['product_id']] ?? null)?->taxes ?? []),
            (string) ($l['discount_percent'] ?? '0'),
        ), $lines);

        return app(PriceCalculator::class)->price($priceLines)->total;
    }

    private function ticket(string $uuid): Ticket
    {
        return Ticket::where('uuid', $uuid)->firstOrFail();
    }

    private function attempt(callable $work): JsonResponse
    {
        try {
            return response()->json($work());
        } catch (TicketProblem $e) {
            return response()->json(['reason' => $e->reason, 'message' => $e->getMessage(), 'ticket' => $e->ticket], $e->status);
        }
    }
}

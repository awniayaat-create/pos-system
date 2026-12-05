<?php

namespace Modules\BranchSync\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\BranchSync\Models\Branch;
use Modules\BranchSync\Models\BranchOrder;

/** Head office side: takes in what branches send. */
class HeadOffice
{
    /**
     * Each order is stored once per branch (the branch's order id is the key), so a
     * batch sent twice after a dropped connection changes nothing.
     *
     * @param  list<array>  $orders
     * @return list<array{key: string, status: string}>
     */
    public function receiveOrders(Branch $branch, array $orders): array
    {
        $results = [];
        foreach ($orders as $order) {
            $key = (string) $order['key'];
            DB::transaction(function () use ($branch, $order, $key) {
                if (BranchOrder::where('branch_id', $branch->id)->where('client_key', $key)->exists()) {
                    return;
                }
                $at = CarbonImmutable::parse($order['ordered_at']);
                $date = $at->setTimezone(config('pos.timezone', 'UTC'))->toDateString();
                $row = BranchOrder::create([
                    'branch_id' => $branch->id, 'client_key' => $key, 'number' => $order['number'],
                    'is_refund' => (bool) $order['is_refund'], 'total' => (int) $order['total'], 'tax' => (int) ($order['tax'] ?? 0),
                    'ordered_at' => $at, 'local_date' => $date, 'payments' => $order['payments'] ?? [],
                ]);
                DB::table('branch_order_lines')->insert(array_map(fn ($line) => [
                    'branch_order_id' => $row->id, 'branch_id' => $branch->id, 'local_date' => $date,
                    'sku' => $line['sku'] ?? null, 'name' => mb_substr($line['name'], 0, 255),
                    'quantity' => $line['quantity'], 'total' => (int) $line['total'],
                ], $order['lines'] ?? []));
            });
            $results[] = ['key' => $key, 'status' => 'accepted'];
        }
        $branch->forceFill(['last_orders_at' => now()])->save();

        return $results;
    }

    /** @param  list<array{sku: string, name: string, quantity: string}>  $items  the branch's whole stock */
    public function receiveStock(Branch $branch, array $items): void
    {
        DB::transaction(function () use ($branch, $items) {
            $items = collect($items)->keyBy('sku')->values()->all();
            DB::table('branch_stock')->where('branch_id', $branch->id)->delete();
            foreach (array_chunk($items, 500) as $chunk) {
                DB::table('branch_stock')->insert(array_map(fn ($item) => [
                    'branch_id' => $branch->id, 'sku' => $item['sku'], 'name' => mb_substr($item['name'], 0, 255),
                    'quantity' => $item['quantity'], 'updated_at' => now(),
                ], $chunk));
            }
            $branch->forceFill(['last_stock_at' => now()])->save();
        });
    }
}

<?php

namespace Modules\BranchSync\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\BranchSync\Services\BranchTokens;
use Modules\BranchSync\Services\HeadOffice;

/** Two demo branches with a week of sales, so the head office screen has something to show. */
class BranchSyncSeeder extends Seeder
{
    public function run(BranchTokens $tokens, HeadOffice $office): void
    {
        $menu = [['KEBAB', 'كباب لحم', 6000], ['TIKKA', 'تكة دجاج', 5000], ['TEA', 'شاي عراقي', 500], ['FALAFEL', 'لفة فلافل', 1000], ['PEPSI', 'ببسي', 750]];
        $branches = [['MNS', 'فرع المنصور', 40], ['KRD', 'فرع الكرادة', 25]];
        mt_srand(7);

        foreach ($branches as [$code, $name, $perDay]) {
            [$branch] = $tokens->create($code, $name);
            $orders = [];
            $n = 0;
            for ($day = 6; $day >= 0; $day--) {
                for ($i = 0; $i < $perDay; $i++) {
                    $lines = [];
                    foreach ((array) array_rand($menu, mt_rand(1, 3)) as $k) {
                        [$sku, $label, $price] = $menu[$k];
                        $qty = mt_rand(1, 3);
                        $lines[] = ['sku' => $sku, 'name' => $label, 'quantity' => (string) $qty, 'total' => $qty * $price];
                    }
                    $total = array_sum(array_column($lines, 'total'));
                    $n++;
                    $orders[] = ['key' => (string) $n, 'number' => sprintf('%s-%05d', $code, $n), 'is_refund' => false, 'total' => $total, 'tax' => 0,
                        'ordered_at' => now()->subDays($day)->setTime(10 + intdiv($i * 12, max(1, $perDay)), mt_rand(0, 59))->min(now())->toIso8601String(),
                        'lines' => $lines, 'payments' => [['name' => mt_rand(0, 3) ? 'نقداً' : 'بطاقة', 'type' => 'cash', 'amount' => $total]]];
                }
            }
            foreach (array_chunk($orders, 50) as $batch) {
                $office->receiveOrders($branch, $batch);
            }
            $office->receiveStock($branch, array_map(fn ($m) => ['sku' => $m[0], 'name' => $m[1], 'quantity' => (string) mt_rand(-2, 80)], $menu));
            $branch->forceFill(['last_seen_at' => $code === 'KRD' ? now()->subHours(2) : now(), 'pending' => $code === 'KRD' ? 4 : 0])->save();
        }
    }
}

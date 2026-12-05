<?php

namespace Modules\Orders\Services;

use App\Core\Money\Money;
use App\Models\User;
use Modules\Orders\Models\Order;

class DashboardCards
{
    public function cards(User $user): array
    {
        if (! $user->hasPermission('orders.view')) {
            return [];
        }

        $today = Order::whereDate('ordered_at', today());
        $yesterday = (int) Order::whereDate('ordered_at', today()->subDay())->sum('total');
        $total = (int) (clone $today)->sum('total');
        $count = (clone $today)->where('is_refund', false)->count();
        $change = $yesterday ? round(($total - $yesterday) / abs($yesterday) * 100) : null;

        return [
            ['key' => 'sales_today', 'label' => __('Sales today'), 'value' => Money::format($total), 'icon' => 'banknote', 'tone' => 'primary',
                'hint' => $change === null ? null : __(':change% vs yesterday', ['change' => ($change > 0 ? '+' : '').$change])],
            ['key' => 'orders_today', 'label' => __('Orders today'), 'value' => (string) $count, 'icon' => 'receipt', 'tone' => 'success'],
            ['key' => 'average_order', 'label' => __('Average order'), 'value' => Money::format($count ? intdiv($total, max(1, $count)) : 0), 'icon' => 'chart-column', 'tone' => 'info'],
            ['key' => 'refunds_today', 'label' => __('Refunds today'), 'value' => Money::format((int) (clone $today)->where('is_refund', true)->sum('total')), 'icon' => 'undo-2', 'tone' => 'warning'],
        ];
    }
}

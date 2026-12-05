<?php

namespace App\Core\Audit;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;

/**
 * The one way to write the audit log. Sensitive cashier actions (discount
 * over the limit, manual price, refund, drawer opened without a sale, cash
 * difference, stock adjustment) must be logged here.
 */
class Audit
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public static function log(string $action, ?Model $subject = null, array $meta = [], ?int $userId = null, ?int $approvedBy = null): ActivityLog
    {
        $request = app()->runningInConsole() ? null : request();

        return ActivityLog::create([
            'user_id' => $userId ?? auth()->id(),
            'approved_by' => $approvedBy,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'meta' => $meta ?: null,
            'ip' => $request?->ip(),
        ]);
    }
}

<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Model;

/** Something the app tells one customer. */
class Notice extends Model
{
    protected $table = 'market_notices';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /** With [once], saying it again changes nothing. */
    public static function tell(int $account, string $kind, string $title, ?string $body = null, ?string $order = null, ?string $once = null): void
    {
        self::insertOrIgnore([
            'account_id' => $account, 'kind' => $kind, 'title' => mb_substr($title, 0, 120), 'body' => $body === null ? null : mb_substr($body, 0, 300),
            'order_uuid' => $order, 'once' => $once, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function toApp(): array
    {
        return $this->only(['id', 'kind', 'title', 'body', 'order_uuid']) + ['read' => $this->read_at !== null, 'at' => $this->created_at?->toIso8601String()];
    }
}

<?php

namespace Modules\Invoices\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesDocument extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['posted_at' => 'datetime'];

    public function lines(): HasMany
    {
        return $this->hasMany(SalesDocumentLine::class)->orderBy('sort');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalesDocumentPayment::class);
    }

    public function isQuote(): bool
    {
        return $this->kind === 'quote';
    }

    public function balance(): int
    {
        return $this->total - $this->paid;
    }

    public function editable(): bool
    {
        return in_array($this->status, $this->isQuote() ? ['draft', 'sent'] : ['draft'], true);
    }

    // Kept as Y-m-d on every database.
    protected function issueDate(): Attribute
    {
        return self::dateOnly();
    }

    protected function dueDate(): Attribute
    {
        return self::dateOnly();
    }

    private static function dateOnly(): Attribute
    {
        return Attribute::make(get: fn ($v) => $v ? CarbonImmutable::parse($v)->toDateString() : null, set: fn ($v) => $v ? CarbonImmutable::parse($v)->toDateString() : null);
    }
}

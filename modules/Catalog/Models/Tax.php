<?php

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Catalog\Data\TaxData;

class Tax extends Model
{
    protected $fillable = ['name', 'type', 'amount', 'price_include', 'sequence', 'is_active'];

    protected function casts(): array
    {
        return ['price_include' => 'boolean', 'is_active' => 'boolean'];
    }

    public function toData(): TaxData
    {
        return new TaxData($this->id, $this->name, $this->type, self::plain((string) $this->amount), $this->price_include);
    }

    /** "10.0000" => "10", "12.5000" => "12.5"; "10" stays "10". */
    public static function plain(string $amount): string
    {
        return (str_contains($amount, '.') ? rtrim(rtrim($amount, '0'), '.') : $amount) ?: '0';
    }
}

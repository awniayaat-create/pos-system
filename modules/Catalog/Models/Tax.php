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
        return new TaxData($this->id, $this->name, $this->type, rtrim(rtrim((string) $this->amount, '0'), '.') ?: '0', $this->price_include);
    }
}

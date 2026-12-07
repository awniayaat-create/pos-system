<?php

namespace Modules\Payments\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Payments\Data\PaymentMethodData;
use Modules\Payments\Enums\PaymentType;

class PaymentMethod extends Model
{
    protected $fillable = ['name', 'type', 'is_active', 'sort', 'journal_code', 'currency', 'wallet', 'merchant_qr', 'require_reference'];

    protected function casts(): array
    {
        return ['type' => PaymentType::class, 'is_active' => 'boolean', 'require_reference' => 'boolean'];
    }

    public function toData(): PaymentMethodData
    {
        return new PaymentMethodData($this->id, $this->name, $this->type, $this->is_active, $this->currency, $this->wallet, $this->merchant_qr, (bool) $this->require_reference, $this->journal_code);
    }
}

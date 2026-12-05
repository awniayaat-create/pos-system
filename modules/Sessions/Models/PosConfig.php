<?php

namespace Modules\Sessions\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Sessions\Data\ConfigData;

class PosConfig extends Model
{
    protected $fillable = ['name', 'code', 'is_active', 'receipt_header', 'receipt_footer', 'options'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'options' => 'array'];
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(PosSession::class);
    }

    public function openSession(): HasOne
    {
        return $this->hasOne(PosSession::class)->where('state', PosSession::OPENED);
    }

    /** @return list<int> payment method ids allowed here (empty = all active) */
    public function paymentMethodIds(): array
    {
        return \DB::table('pos_config_payment_method')->where('pos_config_id', $this->id)->pluck('payment_method_id')->map(fn ($id) => (int) $id)->all();
    }

    public function toData(): ConfigData
    {
        return new ConfigData($this->id, $this->name, $this->code, $this->receipt_header, $this->receipt_footer, $this->paymentMethodIds(), $this->options ?? []);
    }
}

<?php

namespace Modules\Payments\Services;

use Modules\Payments\Contracts\PaymentMethods;
use Modules\Payments\Data\PaymentMethodData;
use Modules\Payments\Models\PaymentMethod;

class EloquentPaymentMethods implements PaymentMethods
{
    public function active(): array
    {
        return PaymentMethod::where('is_active', true)->orderBy('sort')->orderBy('id')->get()
            ->mapWithKeys(fn ($m) => [$m->id => $m->toData()])->all();
    }

    public function all(): array
    {
        return PaymentMethod::orderBy('sort')->orderBy('id')->get()
            ->mapWithKeys(fn ($m) => [$m->id => $m->toData()])->all();
    }

    public function find(int $id): ?PaymentMethodData
    {
        return PaymentMethod::find($id)?->toData();
    }
}

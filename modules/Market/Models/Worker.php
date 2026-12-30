<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Someone looking for work, listed in the app once the shop has approved the profile. */
class Worker extends Model
{
    public const TRADES = [
        'electrician' => 'Electrician', 'plumber' => 'Plumber', 'cooling' => 'Cooling technician', 'builder' => 'Builder', 'painter' => 'House painter',
        'carpenter' => 'Carpenter', 'smith' => 'Blacksmith', 'mechanic' => 'Car mechanic', 'phones' => 'Phone and computer technician', 'chauffeur' => 'Private driver',
        'cook' => 'Cook', 'waiter' => 'Restaurant waiter', 'seller' => 'Shop assistant', 'accountant' => 'Bookkeeper', 'designer' => 'Graphic designer',
        'teacher' => 'Private teacher', 'nurse' => 'Nurse', 'tailor' => 'Tailor', 'barber' => 'Barber', 'cleaner' => 'Cleaning worker', 'guard' => 'Security guard', 'other' => 'Another trade',
    ];

    protected $table = 'market_workers';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['age' => 'integer', 'experience' => 'integer'];
    }

    public function reports(): HasMany
    {
        return $this->hasMany(WorkerReport::class);
    }

    /** @return list<array{key: string, label: string}> */
    public static function trades(): array
    {
        return array_map(fn ($key, $label) => ['key' => $key, 'label' => __($label)], array_keys(self::TRADES), self::TRADES);
    }

    /** As others see it: the phone number is asked for on its own, signed in. */
    public function toApp(): array
    {
        return $this->only(['id', 'name', 'trade', 'city', 'age', 'experience', 'about']) + ['trade_label' => __(self::TRADES[$this->trade] ?? 'Another trade')];
    }

    public function toOwner(): array
    {
        return $this->toApp() + ['phone' => $this->phone, 'state' => $this->state];
    }
}

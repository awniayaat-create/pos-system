<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A shop that asked for Nuqta POS on the vendor's sign-up page. */
class ShopSignup extends Model
{
    public const BUSINESSES = ['shop', 'market', 'restaurant', 'cafe', 'other'];

    public const STATUSES = ['new', 'contacted', 'active', 'rejected'];

    protected $fillable = ['shop', 'owner', 'phone', 'city', 'email', 'business', 'plan', 'branches', 'status', 'notes', 'code', 'code_until', 'ip'];

    protected $hidden = ['ip'];

    protected function casts(): array
    {
        return ['code_until' => 'date:Y-m-d', 'branches' => 'integer'];
    }

    /** wa.me link with the number in international form (Iraqi 07… becomes 9647…). */
    public function whatsapp(?string $text = null): string
    {
        $digits = preg_replace('/\D/', '', $this->phone) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '07')) {
            $digits = '964'.substr($digits, 1);
        }

        return 'https://wa.me/'.$digits.($text !== null ? '?text='.rawurlencode($text) : '');
    }
}

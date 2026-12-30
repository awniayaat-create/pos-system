<?php

namespace Modules\Market\Models;

use App\Core\Photos\PhotoStore;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Market\Support\Discount;
use Modules\Market\Support\Geo;

/** A restaurant or shop in the app. It sells some categories of the catalog. */
class Store extends Model
{
    public const KINDS = ['restaurant', 'market', 'sweets', 'cafe', 'pharmacy', 'shop'];

    protected $table = 'market_stores';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tags' => 'array', 'category_ids' => 'array', 'hours' => 'array', 'lat' => 'float', 'lng' => 'float',
            'is_active' => 'boolean', 'is_featured' => 'boolean', 'paused_until' => 'datetime',
            'offer_percent' => 'integer', 'offer_min' => 'integer', 'offer_max' => 'integer', 'offer_ends_on' => 'date:Y-m-d',
            'min_order' => 'integer', 'delivery_fee' => 'integer', 'fee_per_km' => 'integer', 'free_over' => 'integer',
            'is_partner' => 'boolean', 'auto_approve' => 'boolean', 'commission' => 'float', 'root_category_id' => 'integer', 'open_requested_at' => 'datetime',
            'base_km' => 'float', 'max_km' => 'float', 'prep_min' => 'integer', 'prep_max' => 'integer',
        ];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'market_store_user', 'store_id', 'user_id');
    }

    /** What its seller entered, waiting or decided. */
    public function changes(): HasMany
    {
        return $this->hasMany(Change::class);
    }

    /** The stores a user runs: managers of the app run them all. */
    public function scopeRunBy(Builder $query, User $user): void
    {
        if (! $user->hasPermission('market.manage')) {
            $query->whereHas('users', fn ($q) => $q->whereKey($user->id));
        }
    }

    public function isPaused(): bool
    {
        return $this->paused_until !== null && $this->paused_until->isFuture();
    }

    /** Within its hours (in the shop's local time)? Hours that end before they start go past midnight. */
    public function inHours(?CarbonImmutable $at = null): bool
    {
        if (! $this->hours) {
            return true;
        }
        $at = ($at ?? CarbonImmutable::now())->setTimezone((string) config('pos.timezone'));
        $time = $at->format('H:i');
        $today = $this->hours[$at->dayOfWeek] ?? null;
        if ($today && ($today[0] <= $today[1] ? $time >= $today[0] && $time < $today[1] : $time >= $today[0])) {
            return true;
        }
        $yesterday = $this->hours[($at->dayOfWeek + 6) % 7] ?? null;

        return $yesterday && $yesterday[0] > $yesterday[1] && $time < $yesterday[1];
    }

    public function isOpen(): bool
    {
        return $this->is_active && ! $this->isPaused() && $this->inHours();
    }

    /** "10:00" when it opens later today, for "Opens at…". */
    public function opensAt(): ?string
    {
        if ($this->isPaused()) {
            return $this->paused_until->setTimezone((string) config('pos.timezone'))->format('H:i');
        }
        $now = CarbonImmutable::now((string) config('pos.timezone'));
        $today = $this->hours[$now->dayOfWeek] ?? null;

        return $today && $now->format('H:i') < $today[0] ? $today[0] : null;
    }

    public function distanceTo(?float $lat, ?float $lng): ?float
    {
        return $lat === null || $lng === null || $this->lat === null || $this->lng === null ? null : Geo::km($this->lat, $this->lng, $lat, $lng);
    }

    /** What the delivery costs at a distance; without one, the base fee. */
    public function feeAt(?float $km): int
    {
        $extra = $km !== null && $km > $this->base_km ? (int) ceil($km - $this->base_km) * $this->fee_per_km : 0;

        return $this->delivery_fee + $extra;
    }

    public function reaches(?float $km): bool
    {
        return $km === null || $this->max_km === null || $km <= $this->max_km;
    }

    public function hasOffer(): bool
    {
        return $this->offer_percent > 0 && (! $this->offer_ends_on || $this->offer_ends_on->toDateString() >= now((string) config('pos.timezone'))->toDateString());
    }

    /** What its own offer takes off, without a code. */
    public function offerOff(int $subtotal): int
    {
        return $this->hasOffer() && $subtotal >= $this->offer_min ? Discount::of($subtotal, $this->offer_percent, $this->offer_max) : 0;
    }

    public function rating(): ?float
    {
        return $this->rating_count ? round($this->rating_sum / $this->rating_count, 1) : null;
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? url(PhotoStore::url($this->logo_path)) : null;
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? url(PhotoStore::url($this->cover_path)) : null;
    }

    /** As the app lists it, seen from a delivery address. */
    public function toApp(?float $lat = null, ?float $lng = null): array
    {
        $km = $this->distanceTo($lat, $lng);

        return [
            'id' => $this->id, 'name' => $this->name, 'kind' => $this->kind, 'tags' => $this->tags ?? [], 'description' => $this->description,
            'logo' => $this->logoUrl(), 'cover' => $this->coverUrl(), 'art' => $this->art, 'color' => $this->color,
            'phone' => $this->phone, 'address' => $this->address, 'lat' => $this->lat, 'lng' => $this->lng,
            'open' => $this->isOpen(), 'paused' => $this->isPaused(), 'opens_at' => $this->isOpen() ? null : $this->opensAt(), 'hours' => $this->hours,
            'featured' => $this->is_featured, 'min_order' => $this->min_order, 'fee' => $this->feeAt($km), 'free_over' => $this->free_over,
            'offer' => $this->hasOffer() ? ['percent' => $this->offer_percent, 'min' => $this->offer_min, 'max' => $this->offer_max] : null,
            'eta' => [$this->prep_min, $this->prep_max], 'rating' => $this->rating(), 'rating_count' => $this->rating_count,
            'distance_km' => $km === null ? null : round($km, 1), 'reaches' => $this->reaches($km),
        ];
    }
}

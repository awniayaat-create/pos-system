<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Banner extends Model
{
    protected $table = 'market_banners';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'ends_on' => 'date:Y-m-d'];
    }

    public function scopeShown(Builder $query): void
    {
        $today = now((string) config('pos.timezone'))->toDateString();
        $query->where('is_active', true)->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))->orderBy('sort')->orderBy('id');
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? url(Storage::disk('public')->url($this->image_path)) : null;
    }

    public function toApp(): array
    {
        return $this->only(['id', 'title', 'subtitle', 'art', 'color', 'store_id']) + ['image' => $this->imageUrl()];
    }
}

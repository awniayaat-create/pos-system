<?php

namespace App\Models;

use App\Core\Settings\SettingsRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    /** @return array<string, mixed> */
    public static function allSettings(): array
    {
        return Cache::rememberForever('settings.all', function () {
            if (! Schema::hasTable('settings')) {
                return [];
            }

            return self::query()->pluck('value', 'key')->all();
        });
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::allSettings();
        if (array_key_exists($key, $all)) {
            return $all[$key];
        }

        $registry = app(SettingsRegistry::class);

        return $registry->has($key) ? ($registry->default($key) ?? $default) : $default;
    }

    public static function put(string $key, mixed $value): void
    {
        self::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('settings.all');
    }

    public static function forget(string $key): void
    {
        self::where('key', $key)->delete();
        Cache::forget('settings.all');
    }
}

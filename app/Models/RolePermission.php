<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class RolePermission extends Model
{
    protected $fillable = ['role', 'permission', 'allowed'];

    protected function casts(): array
    {
        return ['allowed' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('role_permissions.matrix'));
        static::deleted(fn () => Cache::forget('role_permissions.matrix'));
    }

    /**
     * Rows saved by an admin, as [role][permission] => bool. A permission
     * with no row falls back to the default its module registered.
     *
     * @return array<string, array<string, bool>>
     */
    public static function matrix(): array
    {
        return Cache::rememberForever('role_permissions.matrix', function () {
            if (! Schema::hasTable('role_permissions')) {
                return [];
            }
            $matrix = [];
            foreach (self::all() as $row) {
                $matrix[$row->role][$row->permission] = $row->allowed;
            }

            return $matrix;
        });
    }
}

<?php

namespace App\Core\Permissions;

use App\Models\RolePermission;

/**
 * Every permission the system knows: the core's own plus those each enabled
 * module declares in module.json. The admin role matrix lists these.
 *
 * Defaults (what a role may do before an admin changes anything) come from
 * register(..., defaults: [...]) and are written by the seeder.
 */
class PermissionRegistry
{
    /** @var array<string, array{group: string, defaults: list<string>}> */
    private array $permissions = [];

    /** @param  list<string>  $defaults  roles allowed by default */
    public function register(string $permission, string $group, array $defaults = []): void
    {
        $this->permissions[$permission] = [
            'group' => $group,
            'defaults' => array_values(array_unique([...($this->permissions[$permission]['defaults'] ?? []), ...$defaults])),
        ];
    }

    /** @return array<string, array{group: string, defaults: list<string>}> */
    public function all(): array
    {
        ksort($this->permissions);

        return $this->permissions;
    }

    public function has(string $permission): bool
    {
        return isset($this->permissions[$permission]);
    }

    public function allows(?string $role, string $permission): bool
    {
        if ($role === null || ! $this->has($permission)) {
            return false;
        }
        if ($role === Roles::OWNER) {
            return true;
        }

        $matrix = RolePermission::matrix();
        if (isset($matrix[$role][$permission])) {
            return $matrix[$role][$permission];
        }

        return in_array($role, $this->permissions[$permission]['defaults'], true);
    }
}

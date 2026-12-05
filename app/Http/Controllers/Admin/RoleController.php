<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\Audit;
use App\Core\Permissions\PermissionRegistry;
use App\Core\Permissions\Roles;
use App\Http\Controllers\Controller;
use App\Models\RolePermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function index(PermissionRegistry $registry): Response
    {
        $matrix = [];
        foreach (Roles::CONFIGURABLE as $role) {
            foreach (array_keys($registry->all()) as $permission) {
                $matrix[$role][$permission] = $registry->allows($role, $permission);
            }
        }

        $groups = [];
        foreach ($registry->all() as $permission => $meta) {
            $groups[$meta['group']][] = ['key' => $permission, 'label' => __($permission)];
        }

        return Inertia::render('Admin/Roles', [
            'roles' => Roles::CONFIGURABLE,
            'groups' => $groups,
            'matrix' => $matrix,
        ]);
    }

    public function update(Request $request, PermissionRegistry $registry): RedirectResponse
    {
        $data = $request->validate(['matrix' => ['required', 'array']]);

        foreach (Roles::CONFIGURABLE as $role) {
            foreach (array_keys($registry->all()) as $permission) {
                if (! isset($data['matrix'][$role]) || ! array_key_exists($permission, $data['matrix'][$role])) {
                    continue;
                }
                RolePermission::updateOrCreate(
                    ['role' => $role, 'permission' => $permission],
                    ['allowed' => (bool) $data['matrix'][$role][$permission]],
                );
            }
        }
        Audit::log('roles.updated');

        return back()->with('success', __('Permissions saved.'));
    }
}

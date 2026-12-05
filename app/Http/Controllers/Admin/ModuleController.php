<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\Audit;
use App\Core\Modules\Module;
use App\Core\Modules\ModuleRegistry;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ModuleController extends Controller
{
    public function index(ModuleRegistry $registry): Response
    {
        $enabled = $registry->enabled();

        return Inertia::render('Admin/Modules', [
            'modules' => array_values(array_map(fn (Module $m) => [
                ...$m->toArray(),
                'enabled' => isset($enabled[$m->name]),
                'dependents' => $registry->dependents($m->name),
            ], $registry->all())),
        ]);
    }

    public function update(Request $request, ModuleRegistry $registry, string $module): RedirectResponse
    {
        $found = $registry->find($module);
        abort_unless($found, 404);
        abort_if($found->core, 422, __('Core modules cannot be switched off.'));

        $enable = $request->boolean('enabled');
        if (! $enable && ($dependents = $registry->dependents($module))) {
            return back()->with('error', __('Switch off these modules first: :list', ['list' => implode(', ', $dependents)]));
        }

        $disabled = $registry->disabledNames();
        $disabled = $enable ? array_values(array_diff($disabled, [$module])) : array_values(array_unique([...$disabled, $module]));
        Setting::put('modules.disabled', $disabled);
        Audit::log($enable ? 'module.enabled' : 'module.disabled', null, ['module' => $module]);

        return back()->with('success', __('Module updated.'));
    }
}

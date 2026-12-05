<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\Audit;
use App\Core\Settings\SettingsRegistry;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    public function index(SettingsRegistry $registry): Response
    {
        $groups = [];
        foreach ($registry->all() as $key => $meta) {
            $groups[$meta['group']][] = [
                'key' => $key,
                'type' => $meta['type'],
                'label' => __($meta['label']),
                'options' => $meta['options'] ?? null,
                'value' => Setting::get($key),
            ];
        }

        return Inertia::render('Admin/Settings', ['groups' => $groups]);
    }

    public function update(Request $request, SettingsRegistry $registry): RedirectResponse
    {
        $rules = [];
        foreach (array_keys($registry->all()) as $key) {
            $rules['values.'.str_replace('.', '__', $key)] = $registry->rules($key);
        }
        // Keys contain dots, which validation treats as nesting, so the form sends a__b for a.b.
        $data = $request->validate($rules)['values'] ?? [];

        foreach ($data as $field => $value) {
            $key = str_replace('__', '.', $field);
            Setting::put($key, $registry->cast($key, $value));
        }
        Audit::log('settings.updated', null, ['keys' => array_map(fn ($k) => str_replace('__', '.', $k), array_keys($data))]);

        return back()->with('success', __('Settings saved.'));
    }
}

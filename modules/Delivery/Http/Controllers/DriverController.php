<?php

namespace Modules\Delivery\Http\Controllers;

use App\Core\Audit\Audit;
use App\Core\Permissions\Roles;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Delivery\Models\Driver;
use Modules\Delivery\Services\Dispatcher;

/** The shop's drivers, the user each signs in with, and how today went. */
class DriverController extends Controller
{
    public function index(Dispatcher $dispatcher): Response
    {
        $board = collect($dispatcher->board())->keyBy('id');

        return Inertia::render('Delivery::Drivers', [
            'drivers' => Driver::orderBy('name')->get()->map(fn (Driver $d) => [
                'id' => $d->id, 'name' => $d->name, 'phone' => $d->phone, 'user_id' => $d->user_id, 'is_active' => $d->is_active,
            ] + ($board[$d->id] ?? ['out' => 0, 'delivered' => 0, 'cash' => 0, 'minutes' => null])),
            'users' => User::where('role', Roles::DRIVER)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $driver = Driver::create($this->validated($request));
        Audit::log('driver.created', $driver, ['name' => $driver->name]);

        return back()->with('success', __('Driver saved.'));
    }

    public function update(Request $request, Driver $driver): RedirectResponse
    {
        $driver->update($this->validated($request, $driver));

        return back()->with('success', __('Driver saved.'));
    }

    private function validated(Request $request, ?Driver $driver = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:40'],
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id'), Rule::unique('drivers', 'user_id')->ignore($driver?->id)],
            'is_active' => ['boolean'],
        ]);
    }
}

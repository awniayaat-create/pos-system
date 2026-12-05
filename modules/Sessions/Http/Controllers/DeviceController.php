<?php

namespace Modules\Sessions\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Sessions\Models\Device;

/** Screens and apps that sell, and the API tokens of paired apps. */
class DeviceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Sessions::Devices/Index', [
            'devices' => Device::with(['user:id,name', 'config:id,name,code'])->orderByDesc('last_seen_at')->limit(200)->get()
                ->map(fn (Device $d) => [
                    'id' => $d->id,
                    'uuid' => $d->uuid,
                    'name' => $d->name,
                    'user' => $d->user?->name,
                    'register' => $d->config?->name,
                    'pending' => $d->pending,
                    'rejected' => $d->rejected,
                    'app_version' => $d->app_version,
                    'user_agent' => $d->user_agent,
                    'last_seen_at' => $d->last_seen_at?->toIso8601String(),
                    'online' => $d->last_seen_at?->gt(now()->subMinutes(3)) ?? false,
                ]),
            'tokens' => PersonalAccessToken::with('tokenable')->latest('id')->limit(200)->get()
                ->map(fn (PersonalAccessToken $t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'user' => $t->tokenable?->name,
                    'last_used_at' => $t->last_used_at?->toIso8601String(),
                    'created_at' => $t->created_at?->toIso8601String(),
                ]),
        ]);
    }

    public function destroy(Request $request, Device $device): RedirectResponse
    {
        abort_if($device->pending > 0, 422, __('This device still holds orders that the server has not seen.'));
        Audit::log('device.forgotten', $device, ['uuid' => $device->uuid], $request->user()->id);
        $device->delete();

        return back()->with('success', __('Device removed.'));
    }

    public function revokeToken(Request $request, PersonalAccessToken $token): RedirectResponse
    {
        Audit::log('api_token.revoked', null, ['token_id' => $token->id, 'name' => $token->name, 'user_id' => $token->tokenable_id], $request->user()->id);
        $token->delete();

        return back()->with('success', __('Access revoked.'));
    }
}

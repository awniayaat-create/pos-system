<?php

namespace App\Http\Controllers;

use App\Core\Audit\Audit;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * The Nuqta app (Android, iPhone, Windows) shows the system's own screens in a web view: the
 * cashier, the kitchen, the manager app... The API lists the screens the user may open and
 * hands a short-lived, single-use signed link that signs the web view in as the same user.
 * Each screen keeps its own permission checks.
 */
class AppScreenController extends Controller
{
    /** screen => [route, permission or null]. "waiter" is drawn by the app itself (native). */
    public const SCREENS = [
        'waiter' => ['waiter.index', 'restaurant.serve'],
        'cashier' => ['pos.index', 'pos.sell'],
        'kitchen' => ['kitchen.index', 'kitchen.view'],
        'manager' => ['manager', 'manager.app'],
        'stock' => ['stock-app.show', 'stock.view'],
        'store_map' => ['storemap.show', 'storemap.view'],
        'dashboard' => ['dashboard', null],
    ];

    public const NATIVE = ['waiter'];

    /** @return list<string> the screens this user can open, in the app's order. */
    public static function screensFor(User $user): array
    {
        return array_values(array_filter(array_keys(self::SCREENS), function (string $key) use ($user) {
            [$route, $permission] = self::SCREENS[$key];

            return Route::has($route) && ($permission === null || $user->hasPermission($permission));
        }));
    }

    /** API: what the signed-in user can open. */
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $request->user()->only(['id', 'name', 'email', 'role', 'locale']),
            'screens' => array_map(fn ($key) => ['key' => $key, 'native' => in_array($key, self::NATIVE, true)], self::screensFor($request->user())),
        ]);
    }

    /** API: the signed link that opens one screen in the app's web view. */
    public function link(Request $request): JsonResponse
    {
        $data = $request->validate(['screen' => ['required', 'string', 'in:'.implode(',', array_keys(self::SCREENS))]]);
        $user = $request->user();
        abort_unless(in_array($data['screen'], self::screensFor($user), true), 403, __('You do not have permission for this page.'));

        $path = URL::temporarySignedRoute('app.open', now()->addMinutes(2), [
            'user' => $user->id, 'screen' => $data['screen'], 'nonce' => Str::random(24),
        ], absolute: false);

        return response()->json(['path' => $path]);
    }

    /** Web: the signed link itself. Works once, for two minutes. */
    public function open(Request $request): RedirectResponse
    {
        abort_unless($request->hasValidSignature(false), 403, __('The link has expired; open it from the app again.'));
        abort_unless(Cache::add('app-open:'.$request->query('nonce'), true, now()->addMinutes(5)), 403, __('The link has expired; open it from the app again.'));
        $screen = (string) $request->query('screen');
        abort_unless(isset(self::SCREENS[$screen]), 404);

        $user = User::find($request->integer('user'));
        abort_unless($user && $user->is_active && in_array($screen, self::screensFor($user), true), 403);
        if (Auth::guard('web')->id() !== $user->id) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
            Audit::log('app.web_login', null, ['screen' => $screen], $user->id);
        }
        // Pages can hide what makes no sense inside the app (for example "install the app").
        $request->session()->put('in_app', true);

        return redirect()->route(self::SCREENS[$screen][0]);
    }
}

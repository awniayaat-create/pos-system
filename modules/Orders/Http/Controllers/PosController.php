<?php

namespace Modules\Orders\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Orders\Services\PosBootstrap;
use Modules\Sessions\Contracts\PosSessions;

/** The cashier screen, and the same data as JSON for apps. */
class PosController extends Controller
{
    /** Pick a register (straight in when there is only one). */
    public function index(Request $request, PosSessions $sessions): Response|RedirectResponse|JsonResponse
    {
        $registers = array_map(fn ($r) => [
            'id' => $r['config']->id, 'name' => $r['config']->name, 'code' => $r['config']->code,
            'open_session' => $r['open_session'] ? ['id' => $r['open_session']->id, 'name' => $r['open_session']->name(), 'opened_by' => $r['opened_by']] : null,
        ], $sessions->registers());

        if ($request->is('api/*')) {
            return response()->json(['registers' => $registers]);
        }
        if (count($registers) === 1) {
            return redirect()->route('pos.screen', $registers[0]['id']);
        }

        return Inertia::render('Orders::Pos/Registers', ['configs' => $registers]);
    }

    public function screen(Request $request, int $posConfig, PosBootstrap $bootstrap): Response
    {
        $props = $bootstrap->forRegister($posConfig, $request->user());
        abort_unless($props, 404);

        return Inertia::render('Orders::Pos/Screen', $props);
    }

    /** For apps: what the screen's page props hold. */
    public function bootstrap(Request $request, int $posConfig, PosBootstrap $bootstrap): JsonResponse
    {
        $props = $bootstrap->forRegister($posConfig, $request->user());
        abort_unless($props, 404);

        return response()->json($props);
    }

    /** What changed in the catalog since the version the device holds. */
    public function catalog(Request $request, ProductCatalog $catalog): JsonResponse
    {
        $since = max(0, $request->integer('since'));
        if ($since > 0 && $catalog->version() < $since) {
            return response()->json(['version' => $since, 'full' => false, 'products' => [], 'removed' => [], 'categories' => null, 'taxes' => null]);
        }

        return response()->json($catalog->changesSince($since));
    }
}

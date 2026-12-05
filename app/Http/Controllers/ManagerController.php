<?php

namespace App\Http\Controllers;

use App\Core\Hooks\Hooks;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The owner's phone app (/manager, also /api/v1/manager): the dashboard's cards and
 * the sections modules add through the 'manager.sections' hook. A section is
 * { key, title, order, kind: compare | rows | hours, ... } (see Pages/Manager/App.vue).
 */
class ManagerController extends Controller
{
    public function page(Request $request, Hooks $hooks): Response
    {
        return Inertia::render('Manager/App', ['initial' => $this->build($request->user(), $hooks)]);
    }

    public function data(Request $request, Hooks $hooks): JsonResponse
    {
        return response()->json($this->build($request->user(), $hooks));
    }

    /** @return array{cards: list<array>, sections: list<array>, at: string} */
    private function build(User $user, Hooks $hooks): array
    {
        $collect = function (string $hook) use ($user, $hooks) {
            $out = [];
            foreach ($hooks->resolve($hook) as $provider) {
                $out = [...$out, ...(is_callable($provider) ? $provider($user) : [])];
            }

            return $out;
        };
        $sections = $collect('manager.sections');
        usort($sections, fn ($a, $b) => ($a['order'] ?? 50) <=> ($b['order'] ?? 50));

        return ['cards' => $collect('dashboard.cards'), 'sections' => $sections, 'at' => now()->toIso8601String()];
    }
}

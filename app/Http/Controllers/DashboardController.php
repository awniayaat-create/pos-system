<?php

namespace App\Http\Controllers;

use App\Core\Hooks\Hooks;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * The home page. Modules add stat cards through the 'dashboard.cards'
     * hook: each handler returns a list of cards for the user.
     */
    public function __invoke(Request $request, Hooks $hooks): Response
    {
        $cards = [];
        foreach ($hooks->resolve('dashboard.cards') as $provider) {
            $cards = [...$cards, ...(is_callable($provider) ? $provider($request->user()) : $provider->cards($request->user()))];
        }

        return Inertia::render('Dashboard', ['cards' => $cards]);
    }
}

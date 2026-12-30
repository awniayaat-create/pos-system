<?php

namespace Modules\Market\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Market\Database\Seeders\MarketSeeder;

/** Who took the sample photos; gone with the sample itself. */
class PhotoCreditsController extends Controller
{
    public function __invoke(): Response
    {
        abort_unless((bool) Setting::get(MarketSeeder::MADE), 404);

        return Inertia::render('Market::Photos', [
            'photos' => array_map(fn ($p) => $p + ['url' => Storage::disk('public')->url(MarketSeeder::PHOTOS."/{$p['file']}.jpg")], MarketSeeder::credits()),
        ]);
    }
}

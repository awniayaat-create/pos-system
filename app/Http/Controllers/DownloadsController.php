<?php

namespace App\Http\Controllers;

use App\Support\AppReleases;
use Inertia\Inertia;
use Inertia\Response;

/** Public page with the Nuqta app for Windows, Android and iPhone, and the offline edition. */
class DownloadsController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Downloads', ['releases' => (object) AppReleases::all(), 'web' => (object) AppReleases::web()]);
    }
}

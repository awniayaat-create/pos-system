<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\Audit;
use App\Core\Photos\GoogleDrive;
use App\Http\Controllers\Controller;
use App\Models\PhotoBackup;
use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Product photos: the light copies here, and the originals in the owner's Google Drive. */
class PhotoController extends Controller
{
    public function __construct(private GoogleDrive $drive) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Photos', [
            'configured' => $this->drive->configured(),
            'connected' => $this->drive->connected(),
            'problem' => Setting::get('drive.problem'),
            'account' => Setting::get('drive.account'),
            'clientId' => Setting::get('drive.client_id'),
            'cdn' => Setting::get('photos.cdn'),
            'callback' => route('admin.photos.callback'),
            'backup' => ['on' => filled(Setting::get('drive.backup_password')), 'last' => Setting::get('drive.backups')[0]['at'] ?? null, 'failed' => Setting::get('drive.backup_failed')],
            'counts' => ['sent' => PhotoBackup::whereNotNull('sent_at')->count(), 'waiting' => PhotoBackup::whereNull('sent_at')->count(), 'stuck' => PhotoBackup::whereNull('sent_at')->where('tries', '>=', PhotoBackup::MAX_TRIES)->count()],
        ]);
    }

    public function configure(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['required', 'string', 'max:200', 'regex:/^[\w\-]+\.apps\.googleusercontent\.com$/'],
            'client_secret' => [$this->drive->configured() ? 'nullable' : 'required', 'string', 'max:200'],
        ]);
        $this->drive->configure($data['client_id'], $data['client_secret'] ?? null);
        Audit::log('photos.drive_configured');

        return back()->with('success', __('Saved. Now connect your account.'));
    }

    public function connect(Request $request): HttpResponse
    {
        abort_unless($this->drive->configured(), 422);
        $request->session()->put('drive.state', $state = Str::random(40));

        return Inertia::location($this->drive->authUrl(route('admin.photos.callback'), $state));
    }

    public function callback(Request $request): RedirectResponse
    {
        $state = $request->session()->pull('drive.state');
        $to = redirect()->route('admin.photos.index');
        if (! $state || ! hash_equals($state, (string) $request->query('state')) || ! $request->query('code')) {
            return $to->with('error', __('Google Drive was not connected. Try again.'));
        }
        try {
            $this->drive->connect((string) $request->query('code'), route('admin.photos.callback'));
        } catch (\Throwable $e) {
            report($e);

            return $to->with('error', __('Google Drive was not connected. Try again.'));
        }
        Audit::log('photos.drive_connected');

        return $to->with('success', __('Google Drive is connected.'));
    }

    public function disconnect(): RedirectResponse
    {
        $this->drive->disconnect();
        Audit::log('photos.drive_disconnected');

        return back()->with('success', __('Google Drive is disconnected. The photos on the site stay.'));
    }

    /** The password that locks the nightly copy of the database. It is never shown again. */
    public function backup(Request $request): RedirectResponse
    {
        $data = $request->validate(['password' => ['nullable', 'string', 'min:10', 'max:100', 'confirmed']]);
        Setting::put('drive.backup_password', filled($data['password'] ?? null) ? Crypt::encryptString($data['password']) : null);
        Audit::log(filled($data['password'] ?? null) ? 'backup.drive_on' : 'backup.drive_off');

        return back()->with('success', __('Saved.'));
    }

    /** The address of a cache in front of the site (Cloudflare). It has to show one of our photos before it is used. */
    public function cdn(Request $request): RedirectResponse
    {
        $data = $request->validate(['cdn' => ['nullable', 'string', 'max:200', 'regex:#^https://[a-z0-9.\-]+/?$#i']]);
        $cdn = $data['cdn'] ?? null ? rtrim($data['cdn'], '/') : null;
        if ($cdn && ($path = $this->anyPhoto())) {
            try {
                $good = Http::timeout(12)->withoutRedirecting()->get("$cdn/storage/$path");
                $good = $good->successful() && str_starts_with((string) $good->header('Content-Type'), 'image/');
            } catch (ConnectionException) {
                $good = false;
            }
            if (! $good) {
                return back()->withErrors(['cdn' => __('This address does not show the site\'s photos yet. Check it in Cloudflare and try again.')]);
            }
        }
        Setting::put('photos.cdn', $cdn);
        Audit::log('photos.cdn_changed', null, ['cdn' => $cdn]);

        return back()->with('success', __('Saved.'));
    }

    private function anyPhoto(): ?string
    {
        foreach (['products', 'market', 'market/sample'] as $dir) {
            foreach (Storage::disk('public')->files($dir) as $path) {
                return $path;
            }
        }

        return null;
    }

    /** Photos from before Drive was connected, and the ones that failed. */
    public function sendAll(): RedirectResponse
    {
        PhotoBackup::whereNull('sent_at')->update(['tries' => 0]);
        $known = PhotoBackup::pluck('path')->flip();
        $new = [];
        foreach (['products', 'market'] as $dir) {
            foreach (Storage::disk('public')->files($dir) as $path) {
                if (! isset($known[$path]) && preg_match('/\.(webp|jpe?g|png)$/i', $path)) {
                    $new[] = ['path' => $path, 'created_at' => now(), 'updated_at' => now()];
                }
            }
        }
        foreach (array_chunk($new, 500) as $rows) {
            PhotoBackup::insertOrIgnore($rows);
        }

        return back()->with('success', __('The photos are on their way to Google Drive. It takes a few minutes.'));
    }
}

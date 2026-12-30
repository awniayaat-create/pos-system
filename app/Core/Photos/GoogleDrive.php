<?php

namespace App\Core\Photos;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The owner's own Google Drive as a safe place for original photos. It asks for "drive.file" only:
 * files this system puts there, nothing else in the account. Customers never load anything from it.
 */
class GoogleDrive
{
    public const SCOPE = 'https://www.googleapis.com/auth/drive.file';

    private const TOKEN = 'https://oauth2.googleapis.com/token';

    public function configured(): bool
    {
        return filled(Setting::get('drive.client_id')) && $this->secret('drive.client_secret') !== null;
    }

    public function connected(): bool
    {
        return $this->configured() && $this->secret('drive.refresh_token') !== null;
    }

    public function configure(string $id, ?string $secret): void
    {
        if ($id !== Setting::get('drive.client_id')) {
            $this->disconnect(); // another client: its permission does not carry over
        }
        Setting::put('drive.client_id', $id);
        if (filled($secret)) {
            Setting::put('drive.client_secret', Crypt::encryptString($secret));
        }
    }

    public function authUrl(string $redirect, string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => Setting::get('drive.client_id'), 'redirect_uri' => $redirect, 'response_type' => 'code',
            'scope' => self::SCOPE, 'access_type' => 'offline', 'prompt' => 'consent', 'state' => $state,
        ]);
    }

    public function connect(string $code, string $redirect): void
    {
        $answer = Http::asForm()->timeout(20)->post(self::TOKEN, $this->client() + ['code' => $code, 'redirect_uri' => $redirect, 'grant_type' => 'authorization_code']);
        $scopes = explode(' ', (string) $answer->json('scope'));
        if (! $answer->successful() || ! $answer->json('refresh_token') || ! in_array(self::SCOPE, $scopes, true)) {
            throw new RuntimeException((string) ($answer->json('error_description') ?? $answer->json('error') ?? 'scope'));
        }
        Setting::put('drive.refresh_token', Crypt::encryptString($answer->json('refresh_token')));
        Setting::put('drive.problem', null);
        Setting::put('drive.folder', null); // perhaps another account: its folder is made anew
        Cache::put('drive.token', Crypt::encryptString($answer->json('access_token')), max(60, (int) $answer->json('expires_in', 3600) - 120));
        $this->about();
    }

    public function disconnect(): void
    {
        foreach (['drive.refresh_token', 'drive.folder', 'drive.account', 'drive.problem'] as $key) {
            Setting::forget($key);
        }
        Cache::forget('drive.token');
    }

    /** Whose Drive it is and how full. @return array{email: ?string, used: int, limit: int} */
    public function about(): array
    {
        $j = $this->http()->get('https://www.googleapis.com/drive/v3/about', ['fields' => 'user(emailAddress),storageQuota(limit,usage)'])->throw()->json();
        $about = ['email' => $j['user']['emailAddress'] ?? null, 'used' => (int) ($j['storageQuota']['usage'] ?? 0), 'limit' => (int) ($j['storageQuota']['limit'] ?? 0)];
        Setting::put('drive.account', $about);

        return $about;
    }

    /** @return string the file's id in Drive */
    public function upload(string $bytes, string $name, string $mime): string
    {
        $mark = 'photo-'.Str::random(24);
        $meta = json_encode(['name' => $name, 'parents' => [$this->folder()]], JSON_UNESCAPED_UNICODE);
        $body = "--$mark\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n$meta\r\n--$mark\r\nContent-Type: $mime\r\n\r\n$bytes\r\n--$mark--";

        return (string) $this->http()->withBody($body, "multipart/related; boundary=$mark")
            ->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id')->throw()->json('id');
    }

    public function download(string $id): string
    {
        return $this->http()->get('https://www.googleapis.com/drive/v3/files/'.rawurlencode($id), ['alt' => 'media'])->throw()->body();
    }

    public function delete(string $id): void
    {
        $this->http()->delete('https://www.googleapis.com/drive/v3/files/'.rawurlencode($id))->throw();
    }

    /** The one folder everything goes into. */
    private function folder(): string
    {
        if ($id = Setting::get('drive.folder')) {
            return $id;
        }
        $id = $this->http()->post('https://www.googleapis.com/drive/v3/files?fields=id', ['name' => 'Wameed photos', 'mimeType' => 'application/vnd.google-apps.folder'])->throw()->json('id');
        Setting::put('drive.folder', $id);

        return (string) $id;
    }

    public function forgetFolder(): void
    {
        Setting::put('drive.folder', null);
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->token())->timeout(60);
    }

    private function token(): string
    {
        if ($kept = Cache::get('drive.token')) {
            return Crypt::decryptString($kept);
        }
        $answer = Http::asForm()->timeout(20)->post(self::TOKEN, $this->client() + ['refresh_token' => $this->secret('drive.refresh_token'), 'grant_type' => 'refresh_token']);
        if ($answer->json('error') === 'invalid_grant') {
            // The owner took the permission back, or it ended: say so on the page and wait for them.
            Setting::forget('drive.refresh_token');
            Setting::put('drive.problem', 'ended');
        }
        $answer->throw();
        Cache::put('drive.token', Crypt::encryptString($answer->json('access_token')), max(60, (int) $answer->json('expires_in', 3600) - 120));

        return $answer->json('access_token');
    }

    private function client(): array
    {
        return ['client_id' => Setting::get('drive.client_id'), 'client_secret' => $this->secret('drive.client_secret')];
    }

    private function secret(string $key): ?string
    {
        $value = Setting::get($key);
        try {
            return $value ? Crypt::decryptString($value) : null;
        } catch (DecryptException) {
            return null; // the server's key changed
        }
    }
}

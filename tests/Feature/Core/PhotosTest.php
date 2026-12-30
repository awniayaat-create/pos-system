<?php

namespace Tests\Feature\Core;

use App\Core\Import\SheetReader;
use App\Core\Photos\GoogleDrive;
use App\Core\Photos\PhotoStore;
use App\Models\PhotoBackup;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/** Light copies here, originals and a locked database copy in the owner's Drive, Cloudflare in front. */
class PhotosTest extends TestCase
{
    use RefreshDatabase;

    private function connect(): void
    {
        Setting::put('drive.client_id', 'abc.apps.googleusercontent.com');
        Setting::put('drive.client_secret', Crypt::encryptString('s'));
        Setting::put('drive.refresh_token', Crypt::encryptString('r'));
    }

    public function test_the_owner_connects_drive_and_originals_go_there(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $photos = app(PhotoStore::class);
        $photos->put(UploadedFile::fake()->image('a.jpg', 3000, 2000), 'products');
        $this->assertSame(0, PhotoBackup::count()); // not connected: the light copy is all

        $this->actingAs(User::factory()->role('manager')->create())->get(route('admin.photos.index'))->assertForbidden();
        $this->actingAs(User::factory()->role('owner')->create())->post(route('admin.photos.configure'), ['client_id' => 'abc.apps.googleusercontent.com', 'client_secret' => 'shh'])->assertSessionHasNoErrors();
        $to = $this->post(route('admin.photos.connect'))->assertRedirect()->headers->get('Location');
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        $this->assertSame([GoogleDrive::SCOPE, 'offline'], [$q['scope'], $q['access_type']]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'at', 'refresh_token' => 'rt', 'expires_in' => 3600, 'scope' => GoogleDrive::SCOPE]),
            '*/drive/v3/about*' => Http::response(['user' => ['emailAddress' => 'me@example.com'], 'storageQuota' => ['limit' => '16106127360', 'usage' => '1000']]),
            '*/upload/drive/v3/files*' => Http::response(['id' => 'file1']),
            '*/drive/v3/files/file1*' => Http::response(UploadedFile::fake()->image('b.jpg', 2000, 1000)->get()),
            '*/drive/v3/files*' => Http::response(['id' => 'folder1']),
        ]);
        $this->get(route('admin.photos.callback', ['state' => 'forged', 'code' => 'c']))->assertSessionHas('error');
        $this->assertFalse(app(GoogleDrive::class)->connected());
        $this->post(route('admin.photos.connect'));
        $this->get(route('admin.photos.callback', ['state' => session('drive.state'), 'code' => 'c']))->assertSessionHas('success');
        $this->get(route('admin.photos.index'))->assertInertia(fn ($p) => $p->where('connected', true)->where('account.email', 'me@example.com')->missing('clientSecret'));
        $this->assertStringNotContainsString('rt', (string) json_encode(Setting::get('drive.refresh_token')) === '"rt"' ? 'rt' : '');

        $path = $photos->put(UploadedFile::fake()->image('b.jpg', 3000, 2000), 'products', 'Kebab');
        $this->assertCount(1, Storage::disk('local')->files('photo-originals'));
        $this->artisan('photos:backup')->assertSuccessful();
        $this->assertSame('file1', PhotoBackup::sole()->drive_id);
        $this->assertCount(0, Storage::disk('local')->files('photo-originals'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'upload') && str_contains($r->body(), 'Kebab') && str_contains($r->body(), 'folder1'));

        Storage::disk('public')->delete($path);
        $this->artisan('photos:backup --restore')->assertSuccessful();
        $this->assertSame(1200, getimagesizefromstring(Storage::disk('public')->get($path))[0]);
        $this->post(route('admin.photos.send'))->assertSessionHas('success');
        $this->assertSame(2, PhotoBackup::count()); // the one from before
    }

    public function test_a_permission_taken_back_is_said_and_photos_still_show(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $this->connect();
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);
        $path = app(PhotoStore::class)->put(UploadedFile::fake()->image('a.png', 300, 200), 'products');
        $this->artisan('photos:backup')->assertSuccessful();
        Storage::disk('public')->assertExists($path);
        $this->assertSame('ended', Setting::get('drive.problem'));
        $this->assertFalse(app(GoogleDrive::class)->connected());
        $this->assertSame(1, PhotoBackup::whereNull('sent_at')->count());
    }

    public function test_cloudflare_is_used_only_once_it_shows_our_photos(): void
    {
        Storage::fake('public');
        $path = app(PhotoStore::class)->put(UploadedFile::fake()->image('a.png', 300, 200), 'products');
        $this->actingAs(User::factory()->role('owner')->create());
        Http::fake(['img.example.com/*' => Http::sequence()->push('nothing', 404)->push('img', 200, ['Content-Type' => 'image/webp'])]);
        $this->put(route('admin.photos.cdn'), ['cdn' => 'https://img.example.com/'])->assertSessionHasErrors('cdn');
        $this->put(route('admin.photos.cdn'), ['cdn' => 'https://img.example.com/'])->assertSessionHasNoErrors();
        $this->assertSame("https://img.example.com/storage/$path", PhotoStore::url($path));
    }

    public function test_the_database_goes_to_drive_locked_with_the_owners_password(): void
    {
        $this->connect();
        $sent = null;
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'at', 'expires_in' => 3600]), '*/upload/drive/v3/files*' => function ($r) use (&$sent) {
            $sent = $r->body();

            return Http::response(['id' => 'z1']);
        }, '*' => Http::response(['id' => 'folder1'])]);
        $this->artisan('backup:drive')->assertSuccessful();
        $this->assertNull($sent); // no password, nothing leaves
        $this->actingAs(User::factory()->role('owner')->create())->put(route('admin.photos.backup'), ['password' => 'long-enough-1', 'password_confirmation' => 'long-enough-1'])->assertSessionHasNoErrors();
        $this->artisan('backup:drive')->assertSuccessful();
        file_put_contents($file = tempnam(sys_get_temp_dir(), 'z'), substr($sent, strpos($sent, "PK\x03\x04"), strrpos($sent, "\r\n--photo-") - strpos($sent, "PK\x03\x04")));
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file));
        $this->assertFalse($zip->getFromName('database.zip'));
        $zip->setPassword('long-enough-1');
        $this->assertStringStartsWith('PK', (string) $zip->getFromName('database.zip'));
        $this->assertSame('z1', Setting::get('drive.backups')[0]['id']);
    }

    public function test_a_sheet_with_outside_references_is_refused(): void
    {
        $zip = new ZipArchive;
        $zip->open($file = tempnam(sys_get_temp_dir(), 'x'), ZipArchive::OVERWRITE);
        $zip->addFromString('xl/worksheets/sheet1.xml', '<!DOCTYPE x [<!ENTITY a SYSTEM "file:///etc/passwd">]><worksheet><sheetData><row><c t="inlineStr"><is><t>&a;</t></is></c></row></sheetData></worksheet>');
        $zip->close();
        $this->expectException(RuntimeException::class);
        app(SheetReader::class)->rows($file);
    }
}

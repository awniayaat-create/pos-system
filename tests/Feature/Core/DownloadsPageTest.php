<?php

namespace Tests\Feature\Core;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DownloadsPageTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = public_path('downloads');
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::delete([$this->dir.'/releases.json', $this->dir.'/Nuqta-1.0.7.apk']);
        parent::tearDown();
    }

    public function test_the_page_lists_the_published_apps_for_anyone(): void
    {
        File::put($this->dir.'/Nuqta-1.0.7.apk', str_repeat('x', 2048));
        File::put($this->dir.'/releases.json', json_encode([
            'android' => ['version' => '1.0.7', 'url' => '/downloads/Nuqta-1.0.7.apk'],
            'windows' => ['version' => '1.0.7', 'url' => '/downloads/NuqtaSetup-1.0.7.exe', 'size' => 5000],
            'partner_android' => ['version' => '1.0.2', 'url' => '/downloads/Qalaa-partner-1.0.2.apk', 'size' => 7000],
            // Never a link to another site, or out of the folder.
            'ios' => ['version' => '1.0.7', 'url' => 'https://evil.example/x.ipa'],
            'offline_server' => ['version' => '9', 'url' => '/downloads/../.env'],
        ]));

        $this->get('/download')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Downloads')
            ->where('releases.android.size', 2048)
            ->where('releases.windows.size', 5000)
            ->where('releases.partner_android.size', 7000)
            ->missing('releases.delivery_android')
            ->missing('releases.ios')
            ->missing('releases.offline_server'));
    }

    public function test_the_delivery_apps_open_in_the_browser_once_uploaded(): void
    {
        $this->get('/download')->assertInertia(fn (AssertableInertia $page) => $page->where('web', []));
        File::ensureDirectoryExists(base_path('webapps/partners'));
        File::put(base_path('webapps/partners/index.html'), 'x');
        try {
            $this->get('/download')->assertInertia(fn (AssertableInertia $page) => $page->where('web', ['partner' => url('partners').'/']));
        } finally {
            File::deleteDirectory(base_path('webapps'));
        }
    }

    public function test_nothing_published_yet_is_an_empty_list(): void
    {
        File::delete($this->dir.'/releases.json');
        $this->get('/download')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Downloads')->where('releases', []));
    }
}

<?php

namespace Tests\Feature\Offline;

use App\Services\DatabaseBackupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** The offline edition's backups (the panel's buttons run these commands). Needs MariaDB/MySQL. */
class BackupTest extends TestCase
{
    private ?string $dir = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mysql' && DB::getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Backups are for the MariaDB of the offline edition.');
        }
        $this->dir = sys_get_temp_dir().'/nuqta-backup-test-'.uniqid();
        config(['backup.path' => $this->dir]);
    }

    protected function tearDown(): void
    {
        if ($this->dir) {
            File::deleteDirectory($this->dir);
            // The other tests expect empty tables (RefreshDatabase migrates only once per run).
            $this->artisan('migrate:fresh', ['--force' => true]);
        }
        parent::tearDown();
    }

    public function test_backup_now_list_tables_restore_and_merge(): void
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--force' => true]);
        $products = DB::table('products')->count();

        $this->artisan('backup:run --force')->assertSuccessful();
        $zip = collect(File::files($this->dir))->first(fn ($f) => $f->getExtension() === 'zip');
        $this->assertNotNull($zip);

        $this->artisan('backup:tables', ['file' => $zip->getFilename()])->assertSuccessful();
        $tables = array_column(app(DatabaseBackupService::class)->tablesIn($zip->getPathname()), 'table');
        $this->assertContains('products', $tables);

        DB::table('products')->delete();
        $this->artisan('backup:restore', ['file' => $zip->getPathname(), '--force' => true])->assertSuccessful();
        $this->assertSame($products, DB::table('products')->count());

        // Merge only adds what is missing.
        DB::table('products')->where('id', DB::table('products')->max('id'))->delete();
        $this->artisan('backup:restore', ['file' => $zip->getPathname(), '--force' => true, '--merge' => true, '--tables' => 'products'])->assertSuccessful();
        $this->assertSame($products, DB::table('products')->count());

        // Nothing to update: --before-update makes no backup.
        $before = count(File::files($this->dir));
        $this->artisan('backup:run --before-update')->assertSuccessful();
        $this->assertCount($before, File::files($this->dir));
    }
}

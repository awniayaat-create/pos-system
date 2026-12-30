<?php

namespace App\Console\Commands;

use App\Core\Photos\GoogleDrive;
use App\Models\Setting;
use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Tonight's copy of the database in the owner's Google Drive, so that it outlives the server. It is locked (AES-256)
 * with a password only the owner has; without one nothing leaves the server.
 */
class BackupToDrive extends Command
{
    private const KEEP = 14;

    /** It is sent from memory, and the server is small. */
    private const MOST = 80_000_000;

    protected $signature = 'backup:drive';

    protected $description = 'Send a locked copy of the database to Google Drive';

    public function handle(GoogleDrive $drive, DatabaseBackupService $backups): int
    {
        $password = Setting::get('drive.backup_password');
        if (! $password || ! $drive->connected()) {
            return self::SUCCESS;
        }
        $dir = storage_path('app/private/drive-backup-'.Str::random(12));
        try {
            $plain = $backups->createDatabaseZip($dir);
            $zip = new ZipArchive;
            $zip->open($locked = "$dir/locked.zip", ZipArchive::CREATE);
            $zip->addFile($plain, 'database.zip');
            if (! $zip->setEncryptionName('database.zip', ZipArchive::EM_AES_256, Crypt::decryptString($password)) || ! $zip->close()) {
                throw new \RuntimeException('The backup could not be locked.');
            }
            if (filesize($locked) > self::MOST) {
                throw new \RuntimeException('The backup is too big to send.');
            }
            $id = $drive->upload((string) file_get_contents($locked), 'database-'.now((string) config('pos.timezone'))->format('Y-m-d-Hi').'.zip', 'application/zip');
            $kept = [['id' => $id, 'at' => now()->toIso8601String(), 'size' => filesize($locked)], ...Setting::get('drive.backups', []) ?? []];
            foreach (array_slice($kept, self::KEEP) as $old) {
                rescue(fn () => $drive->delete($old['id']), report: false);
            }
            Setting::put('drive.backups', array_slice($kept, 0, self::KEEP));
            Setting::put('drive.backup_failed', null);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            report($e);
            Setting::put('drive.backup_failed', now()->toIso8601String());

            return self::FAILURE;
        } finally {
            File::deleteDirectory($dir);
        }
    }
}

<?php

namespace App\Console\Commands;

use App\Core\Photos\GoogleDrive;
use App\Core\Photos\PhotoStore;
use App\Models\PhotoBackup;
use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Storage;

/** Sends waiting originals to the owner's Google Drive; --restore brings back light copies the server lost. */
class BackupPhotos extends Command
{
    protected $signature = 'photos:backup {--limit=60} {--restore : Make missing light copies again from Google Drive}';

    protected $description = 'Send original photos to Google Drive, or bring missing ones back';

    public function handle(GoogleDrive $drive, PhotoStore $photos): int
    {
        if (! $drive->connected()) {
            return self::SUCCESS;
        }

        return $this->option('restore') ? $this->restore($drive, $photos) : $this->send($drive);
    }

    private function send(GoogleDrive $drive): int
    {
        $rows = PhotoBackup::whereNull('sent_at')->where('tries', '<', PhotoBackup::MAX_TRIES)->orderBy('tries')->orderBy('id')->limit((int) $this->option('limit'))->get();
        foreach ($rows as $row) {
            $disk = Storage::disk($row->original_path ? 'local' : 'public');
            $path = $row->original_path ?? $row->path;
            if (! $disk->exists($path)) {
                $row->delete(); // the product was deleted meanwhile

                continue;
            }
            try {
                $name = ($row->label ? $row->label.' · ' : '').$row->id.'.'.pathinfo($path, PATHINFO_EXTENSION);
                $id = $drive->upload((string) $disk->get($path), $name, $disk->mimeType($path) ?: 'image/jpeg');
            } catch (\Throwable $e) {
                $row->increment('tries');
                if ($e instanceof RequestException && $e->response->status() === 404) {
                    $drive->forgetFolder(); // the owner deleted it
                }
                $this->warn($e instanceof RequestException ? 'Google answered '.$e->response->status() : 'Google Drive is not reachable');
                break; // full, limited or offline: the rest waits for the next run
            }
            $row->update(['drive_id' => $id, 'sent_at' => now(), 'original_path' => null]);
            if ($path !== $row->path) {
                Storage::disk('local')->delete($path);
            }
        }

        return self::SUCCESS;
    }

    private function restore(GoogleDrive $drive, PhotoStore $photos): int
    {
        $back = 0;
        foreach (PhotoBackup::whereNotNull('drive_id')->lazyById() as $row) {
            if (! Storage::disk('public')->exists($row->path)) {
                try {
                    Storage::disk('public')->put($row->path, $photos->small($drive->download($row->drive_id)));
                    $back++;
                } catch (\Throwable) {
                    $this->warn("Could not bring back {$row->path}");
                }
            }
        }
        $this->info("$back photos brought back.");

        return self::SUCCESS;
    }
}

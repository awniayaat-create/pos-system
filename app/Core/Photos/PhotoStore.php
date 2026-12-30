<?php

namespace App\Core\Photos;

use App\Models\PhotoBackup;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Saves a photo people will look at: turned upright, made small, and rewritten (so the place it was
 * taken at, which phones write into photos, does not leave with it). With Google Drive connected the original goes there too.
 */
class PhotoStore
{
    public const LONGEST = 1200;

    /** Bigger than any phone's photo; more would fill the memory when opened. */
    private const MAX_PIXELS = 36_000_000;

    public function __construct(private GoogleDrive $drive) {}

    /** @return string its path on the public disk */
    public function put(UploadedFile $file, string $dir, ?string $label = null, int $longest = self::LONGEST): string
    {
        $path = trim($dir, '/').'/'.Str::random(40).'.webp';
        Storage::disk('public')->put($path, $this->small((string) $file->get(), $longest));
        if ($this->drive->connected()) {
            $original = $file->store('photo-originals', 'local');
            PhotoBackup::create(['path' => $path, 'original_path' => $original ?: null, 'label' => $label === null ? null : mb_substr($label, 0, 160)]);
        }

        return $path;
    }

    /** Where people load it from: Cloudflare (or another cache in front of the site) once its address is set, else the site. */
    public static function url(string $path): string
    {
        $cdn = Setting::get('photos.cdn');

        return $cdn ? $cdn.'/storage/'.ltrim($path, '/') : Storage::disk('public')->url($path);
    }

    /** The photo as WebP, no side longer than [longest]. */
    public function small(string $bytes, int $longest = self::LONGEST): string
    {
        $size = @getimagesizefromstring($bytes);
        if (! $size || $size[0] * $size[1] > self::MAX_PIXELS || ! ($image = @imagecreatefromstring($bytes))) {
            throw ValidationException::withMessages(['photo' => __('This photo cannot be opened: pick another one.')]);
        }
        $image = $this->upright($image, $bytes, $size[2]);
        [$w, $h] = [imagesx($image), imagesy($image)];
        $by = min(1, $longest / max($w, $h));
        $out = imagecreatetruecolor($nw = max(1, (int) round($w * $by)), $nh = max(1, (int) round($h * $by)));
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopyresampled($out, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagewebp($out, null, 80);

        return (string) ob_get_clean();
    }

    private function upright(\GdImage $image, string $bytes, int $type): \GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $image;
        }
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $bytes);
        rewind($stream);
        $turn = match ((int) (@exif_read_data($stream)['Orientation'] ?? 1)) {
            3 => 180, 6 => -90, 8 => 90, default => 0,
        };

        return $turn ? (imagerotate($image, $turn, 0) ?: $image) : $image;
    }
}

<?php

namespace App\Support;

/**
 * The app builds offered on /download, read from public/downloads/releases.json.
 * .github/workflows/apps.yml and offline-windows.yml upload the files next to it and merge
 * their entries in, e.g. {"android": {"version": "1.0.12", "url": "/downloads/Nuqta-1.0.12.apk"}}.
 * On the live server public/downloads is a folder of the host (deploy/aws/docker-compose.shared.yml).
 */
class AppReleases
{
    public const PLATFORMS = [
        'windows', 'android', 'ios', 'offline_server',
        // The delivery apps (mobile/delivery, .github/workflows/delivery-apps.yml): customers, then drivers and restaurants.
        'delivery_android', 'delivery_ios', 'partner_android', 'partner_ios',
    ];

    /** The delivery apps in the browser: address → folder in webapps/ (served by deploy/aws/nginx.conf). */
    public const WEB = ['delivery' => 'wameed', 'partner' => 'partners'];

    /** @return array<string, string> app → where it opens, for those uploaded to this server */
    public static function web(): array
    {
        return array_map(fn ($dir) => url($dir).'/', array_filter(self::WEB, fn ($dir) => is_file(base_path("webapps/{$dir}/index.html"))));
    }

    /** @return array<string, array{version: string, url: string, size: int|null}> */
    public static function all(): array
    {
        $path = public_path('downloads/releases.json');
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($data)) {
            return [];
        }

        $out = [];
        foreach (self::PLATFORMS as $platform) {
            $entry = $data[$platform] ?? null;
            $url = is_array($entry) ? (string) ($entry['url'] ?? '') : '';
            // Only files of this site: never an address someone slipped into the manifest.
            if ($url === '' || ! str_starts_with($url, '/downloads/') || str_contains($url, '..') || empty($entry['version'])) {
                continue;
            }
            $file = public_path(ltrim($url, '/'));
            $out[$platform] = [
                'version' => (string) $entry['version'],
                'url' => $url,
                'size' => is_file($file) ? filesize($file) : (isset($entry['size']) ? (int) $entry['size'] : null),
            ];
        }

        return $out;
    }
}

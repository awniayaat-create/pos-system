<?php

namespace App\Core\Sound;

use App\Models\Setting;

/** The shop's sound defaults (settings `sound.*`) as the web screens and the apps receive them. */
final class SoundDefaults
{
    /** @return array{enabled: bool, volume: int, theme: string, keys: bool} */
    public static function forClients(): array
    {
        return [
            'enabled' => (bool) Setting::get('sound.enabled', true),
            'volume' => max(0, min(100, (int) Setting::get('sound.volume', 60))),
            'theme' => (string) Setting::get('sound.theme', 'classic'),
            'keys' => (bool) Setting::get('sound.keys', false),
        ];
    }
}

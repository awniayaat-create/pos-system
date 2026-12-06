<?php

namespace App\Http\Controllers;

use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The user guide inside the app (resources/docs/guide.<locale>.md, Arabic when there is none for the locale). */
class HelpController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Help', self::guide(app()->getLocale()));
    }

    /** @return array{title: string, intro: string, sections: list<array{id: string, title: string, html: string, text: string}>} */
    public static function guide(string $locale): array
    {
        $path = resource_path("docs/guide.$locale.md");
        $markdown = file_get_contents(is_file($path) ? $path : resource_path('docs/guide.ar.md'));
        $parts = preg_split('/^## /m', $markdown);
        $head = array_shift($parts);
        preg_match('/^# (.+)$/m', $head, $m);
        $render = fn (string $md) => Str::markdown($md, ['html_input' => 'escape', 'allow_unsafe_links' => false]);

        return [
            'title' => trim($m[1] ?? 'Guide'),
            'intro' => $render(trim(preg_replace('/^# .+$/m', '', $head))),
            'sections' => array_map(function (string $part, int $i) use ($render) {
                [$title, $body] = array_pad(explode("\n", $part, 2), 2, '');

                return ['id' => 's'.($i + 1), 'title' => trim($title), 'html' => $render(trim($body)), 'text' => mb_strtolower(strip_tags($title.' '.$body))];
            }, $parts, array_keys($parts)),
        ];
    }
}

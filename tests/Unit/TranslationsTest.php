<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Every module's lang file is merged into one table, so one English key must mean one thing everywhere. */
class TranslationsTest extends TestCase
{
    public function test_no_key_has_two_different_arabic_translations(): void
    {
        $root = dirname(__DIR__, 2);
        $seen = [];
        $conflicts = [];
        foreach (array_merge([$root.'/lang/ar.json'], glob($root.'/modules/*/lang/ar.json')) as $file) {
            foreach (json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) as $key => $value) {
                if (isset($seen[$key]) && $seen[$key][0] !== $value) {
                    $conflicts[] = "\"{$key}\": {$seen[$key][1]} says \"{$seen[$key][0]}\", ".basename(dirname($file, 2))." says \"{$value}\"";
                }
                $seen[$key] ??= [$value, basename(dirname($file, 2))];
            }
        }

        $this->assertSame([], $conflicts, "Use a more specific English key:\n".implode("\n", $conflicts));
    }
}

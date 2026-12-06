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

    /** Kurdish (Sorani) covers every key Arabic has, with the same placeholders. */
    public function test_kurdish_translates_every_key_with_its_placeholders(): void
    {
        $root = dirname(__DIR__, 2);
        $missing = [];
        foreach (array_merge([$root.'/lang/ar.json'], glob($root.'/modules/*/lang/ar.json')) as $file) {
            $ckbFile = dirname($file).'/ckb.json';
            $ckb = is_file($ckbFile) ? json_decode(file_get_contents($ckbFile), true, flags: JSON_THROW_ON_ERROR) : [];
            foreach (array_keys(json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)) as $key) {
                if (! isset($ckb[$key]) || $ckb[$key] === '') {
                    $missing[] = basename(dirname($file, 2)).": \"{$key}\"";

                    continue;
                }
                preg_match_all('/:[a-z_]+/', $key, $want);
                foreach ($want[0] as $placeholder) {
                    if (! str_contains($ckb[$key], $placeholder)) {
                        $missing[] = basename(dirname($file, 2)).": \"{$key}\" lost {$placeholder}";
                    }
                }
            }
        }

        $this->assertSame([], $missing, "Add these to the module's lang/ckb.json:\n".implode("\n", $missing));
    }
}

<?php

namespace Tests\Feature\Core;

use App\Core\Modules\ModuleRegistry;
use Tests\TestCase;

/**
 * Keeps the modular monolith modular (docs/adr/0004-modular-monolith.md):
 * a module may use another module only through its Contracts, Events,
 * Http\Resources or Support namespaces, and only if it declares it in "requires".
 */
class ArchitectureTest extends TestCase
{
    private const PUBLIC_NAMESPACES = ['Contracts', 'Events', 'Enums', 'Support', 'Data'];

    public function test_modules_use_each_other_only_through_public_namespaces(): void
    {
        $violations = [];
        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($this->phpFiles($module->path) as $file) {
                preg_match_all('/^use Modules\\\\(\w+)\\\\(\w+)/m', file_get_contents($file), $matches, PREG_SET_ORDER);
                foreach ($matches as [, $other, $namespace]) {
                    if ($other === $module->name) {
                        continue;
                    }
                    if (! in_array($other, $this->allRequirements($module->name), true)) {
                        $violations[] = "{$file}: uses {$other} but {$module->name} does not require it";
                    } elseif (! in_array($namespace, self::PUBLIC_NAMESPACES, true) && ! str_contains(strtolower($file), '/tests/')) {
                        $violations[] = "{$file}: uses {$other}\\{$namespace} (only ".implode(', ', self::PUBLIC_NAMESPACES).' are public)';
                    }
                }
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }

    public function test_controllers_do_not_hold_business_logic_queries_for_other_modules(): void
    {
        $violations = [];
        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($this->phpFiles($module->path.'/Http/Controllers') as $file) {
                if (preg_match('/DB::(beginTransaction|transaction)/', file_get_contents($file))) {
                    $violations[] = "{$file}: transactions belong in an Action or Service";
                }
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }

    public function test_core_does_not_depend_on_modules(): void
    {
        $violations = [];
        foreach ($this->phpFiles(app_path()) as $file) {
            if (preg_match('/^use Modules\\\\/m', file_get_contents($file))) {
                $violations[] = $file;
            }
        }

        $this->assertSame([], $violations, 'The core must not import module code: '.implode(', ', $violations));
    }

    /** @return list<string> a module's requirements, direct and indirect */
    private function allRequirements(string $name, array $seen = []): array
    {
        $module = app(ModuleRegistry::class)->find($name);
        foreach ($module?->requires ?? [] as $required) {
            if (! in_array($required, $seen, true)) {
                $seen[] = $required;
                $seen = $this->allRequirements($required, $seen);
            }
        }

        return $seen;
    }

    /** @return list<string> */
    private function phpFiles(string $dir): array
    {
        if (! is_dir($dir)) {
            return [];
        }
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}

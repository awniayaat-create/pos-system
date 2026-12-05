<?php

namespace App\Core\Modules;

use App\Models\Setting;
use RuntimeException;

/**
 * Finds the modules under modules/, works out which are enabled and the order
 * they load in (a module loads after every module it requires).
 *
 * Core modules are always enabled. Optional modules are switched off by
 * listing their names in the `modules.disabled` setting.
 */
class ModuleRegistry
{
    /** @var array<string, Module>|null */
    private ?array $all = null;

    /** @param  list<string>  $paths  directories that hold module folders */
    public function __construct(private array $paths) {}

    /**
     * @return array<string, Module> every module found, keyed by name
     */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }

        $modules = [];
        foreach ($this->paths as $base) {
            foreach (glob(rtrim($base, '/').'/*/module.json') ?: [] as $manifest) {
                $dir = dirname($manifest);
                if (str_starts_with(basename($dir), '_')) {
                    continue; // _template and other scaffolding
                }
                $module = Module::fromManifest($dir);
                $modules[$module->name] = $module;
            }
        }
        ksort($modules);

        return $this->all = $modules;
    }

    public function find(string $name): ?Module
    {
        return $this->all()[$name] ?? null;
    }

    /** @return list<string> */
    public function disabledNames(): array
    {
        try {
            return array_values((array) Setting::get('modules.disabled', []));
        } catch (\Throwable) {
            return []; // no database yet (first install): everything on
        }
    }

    public function isEnabled(string $name): bool
    {
        return array_key_exists($name, $this->enabled());
    }

    /**
     * Enabled modules in load order. A module whose requirement is missing
     * or disabled is left out too.
     *
     * @return array<string, Module>
     */
    public function enabled(): array
    {
        $disabled = $this->disabledNames();
        $candidates = array_filter(
            $this->all(),
            fn (Module $m) => $m->core || ! in_array($m->name, $disabled, true),
        );

        // Drop modules whose requirements are not available, until stable.
        do {
            $before = count($candidates);
            $candidates = array_filter(
                $candidates,
                fn (Module $m) => array_diff($m->requires, array_keys($candidates)) === [],
            );
        } while (count($candidates) !== $before);

        return $this->sort($candidates);
    }

    /**
     * Names of enabled modules that require the given one.
     *
     * @return list<string>
     */
    public function dependents(string $name): array
    {
        return array_values(array_map(
            fn (Module $m) => $m->name,
            array_filter($this->enabled(), fn (Module $m) => in_array($name, $m->requires, true)),
        ));
    }

    /**
     * @param  array<string, Module>  $modules
     * @return array<string, Module>
     */
    private function sort(array $modules): array
    {
        $sorted = [];
        $visiting = [];

        $visit = function (Module $module) use (&$visit, &$sorted, &$visiting, $modules): void {
            if (isset($sorted[$module->name])) {
                return;
            }
            if (isset($visiting[$module->name])) {
                throw new RuntimeException("Circular module dependency at {$module->name}.");
            }
            $visiting[$module->name] = true;
            foreach ($module->requires as $required) {
                $visit($modules[$required]);
            }
            unset($visiting[$module->name]);
            $sorted[$module->name] = $module;
        };

        foreach ($modules as $module) {
            $visit($module);
        }

        return $sorted;
    }
}

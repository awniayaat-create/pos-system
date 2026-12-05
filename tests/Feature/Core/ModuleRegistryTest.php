<?php

namespace Tests\Feature\Core;

use App\Core\Modules\ModuleRegistry;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleRegistryTest extends TestCase
{
    use RefreshDatabase;

    private function registry(): ModuleRegistry
    {
        return new ModuleRegistry([base_path('tests/Fixtures/modules')]);
    }

    public function test_finds_modules_and_loads_them_after_their_requirements(): void
    {
        $registry = $this->registry();

        $this->assertSame(['Alpha', 'Beta', 'Gamma'], array_keys($registry->all()));
        $this->assertSame(['Alpha', 'Beta', 'Gamma'], array_keys($registry->enabled()));
        $this->assertSame('ألفا', $registry->find('Alpha')->title('ar'));
    }

    public function test_disabling_a_module_also_drops_the_modules_that_need_it(): void
    {
        Setting::put('modules.disabled', ['Beta']);

        $enabled = $this->registry()->enabled();

        $this->assertSame(['Alpha'], array_keys($enabled));
    }

    public function test_core_modules_cannot_be_disabled(): void
    {
        Setting::put('modules.disabled', ['Alpha']);

        $this->assertTrue($this->registry()->isEnabled('Alpha'));
    }

    public function test_lists_enabled_dependents(): void
    {
        $this->assertSame(['Beta'], $this->registry()->dependents('Alpha'));
        $this->assertSame([], $this->registry()->dependents('Gamma'));
    }

    public function test_the_template_folder_is_not_a_module(): void
    {
        $this->assertArrayNotHasKey('Example', app(ModuleRegistry::class)->all());
    }
}

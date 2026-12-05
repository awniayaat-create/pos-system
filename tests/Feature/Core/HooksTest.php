<?php

namespace Tests\Feature\Core;

use App\Core\Hooks\Hooks;
use Tests\TestCase;

class HooksTest extends TestCase
{
    public function test_handlers_run_in_priority_order(): void
    {
        $hooks = new Hooks;
        $hooks->add('price', fn (int $p) => $p * 2, priority: 20);
        $hooks->add('price', fn (int $p) => $p + 10, priority: 10);

        $this->assertSame(30, $hooks->filter('price', 5)); // (5 + 10) * 2
        $this->assertSame(5, $hooks->filter('nothing', 5));
        $this->assertCount(2, $hooks->get('price'));
    }
}

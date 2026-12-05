<?php

namespace App\Core\Hooks;

/**
 * Named extension points. A module adds a class (or callable) to a hook, and
 * the owner of the hook runs them in priority order. Used for price rules,
 * receipt blocks, payment gateways, report types and cashier screen actions.
 *
 *   app(Hooks::class)->add('pricing.rules', MemberDiscountRule::class, priority: 50);
 *   foreach (app(Hooks::class)->resolve('pricing.rules') as $rule) { ... }
 */
class Hooks
{
    /** @var array<string, list<array{handler: mixed, priority: int}>> */
    private array $hooks = [];

    public function add(string $hook, mixed $handler, int $priority = 100): void
    {
        $this->hooks[$hook][] = ['handler' => $handler, 'priority' => $priority];
    }

    /** @return list<mixed> handlers as registered (class names stay strings) */
    public function get(string $hook): array
    {
        $entries = $this->hooks[$hook] ?? [];
        usort($entries, fn ($a, $b) => $a['priority'] <=> $b['priority']);

        return array_column($entries, 'handler');
    }

    /** @return list<mixed> handlers with class names resolved from the container */
    public function resolve(string $hook): array
    {
        return array_map(
            fn ($handler) => is_string($handler) && class_exists($handler) ? app($handler) : $handler,
            $this->get($hook),
        );
    }

    /**
     * Pass a value through every handler of a hook in order; each handler
     * receives the value and returns the (possibly changed) value.
     */
    public function filter(string $hook, mixed $value, mixed ...$args): mixed
    {
        foreach ($this->resolve($hook) as $handler) {
            $value = is_callable($handler) ? $handler($value, ...$args) : $handler->handle($value, ...$args);
        }

        return $value;
    }
}

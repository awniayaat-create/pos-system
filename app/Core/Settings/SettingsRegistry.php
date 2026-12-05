<?php

namespace App\Core\Settings;

/**
 * Settings that modules expose on the admin settings page. Each entry says
 * its type and default; values live in the settings table (App\Models\Setting).
 */
class SettingsRegistry
{
    /** @var array<string, array{group: string, type: string, default: mixed, label: string, options?: array<string, string>}> */
    private array $settings = [];

    /**
     * @param  string  $type  text|number|boolean|select|color
     * @param  array<string, string>  $options  for select
     */
    public function register(string $key, string $group, string $type, mixed $default, string $label, array $options = []): void
    {
        $this->settings[$key] = array_filter([
            'group' => $group,
            'type' => $type,
            'default' => $default,
            'label' => $label,
            'options' => $options ?: null,
        ], fn ($v) => $v !== null);
    }

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        return $this->settings;
    }

    public function has(string $key): bool
    {
        return isset($this->settings[$key]);
    }

    public function default(string $key): mixed
    {
        return $this->settings[$key]['default'] ?? null;
    }

    public function rules(string $key): array
    {
        return match ($this->settings[$key]['type'] ?? 'text') {
            'number' => ['nullable', 'numeric'],
            'boolean' => ['boolean'],
            'select' => ['nullable', 'in:'.implode(',', array_keys($this->settings[$key]['options'] ?? []))],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            default => ['nullable', 'string', 'max:2000'],
        };
    }

    public function cast(string $key, mixed $value): mixed
    {
        return match ($this->settings[$key]['type'] ?? 'text') {
            'number' => $value === null || $value === '' ? null : $value + 0,
            'boolean' => (bool) $value,
            default => $value,
        };
    }
}

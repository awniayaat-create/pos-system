<?php

namespace App\Core\Modules;

/**
 * One module as described by its modules/<Name>/module.json.
 */
final class Module
{
    /**
     * @param  array<string, string>  $title
     * @param  list<string>  $requires
     * @param  list<string>  $permissions
     * @param  list<array<string, mixed>>  $menu
     */
    public function __construct(
        public readonly string $name,
        public readonly string $path,
        public readonly array $title,
        public readonly string $version,
        public readonly bool $core,
        public readonly array $requires,
        public readonly ?string $provider,
        public readonly array $permissions,
        public readonly array $menu,
    ) {}

    public static function fromManifest(string $path): self
    {
        $data = json_decode((string) file_get_contents($path.'/module.json'), true, flags: JSON_THROW_ON_ERROR);

        return new self(
            name: $data['name'],
            path: $path,
            title: $data['title'] ?? ['en' => $data['name']],
            version: $data['version'] ?? '0.0.0',
            core: (bool) ($data['core'] ?? false),
            requires: $data['requires'] ?? [],
            provider: $data['provider'] ?? null,
            permissions: $data['permissions'] ?? [],
            menu: $data['menu'] ?? [],
        );
    }

    public function title(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $this->title[$locale] ?? $this->title['en'] ?? $this->name;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'title' => $this->title(),
            'version' => $this->version,
            'core' => $this->core,
            'requires' => $this->requires,
        ];
    }
}

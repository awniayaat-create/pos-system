# Modules

Every folder here is one feature of the system. A module holds everything for its feature:

```
modules/Catalog/
├── module.json                    name, version, core?, requires, permissions, menu
├── CatalogServiceProvider.php     extends App\Core\Modules\ModuleServiceProvider
├── Models/ Services/ Actions/     the module's own code
├── Contracts/ Events/ Enums/      the module's PUBLIC API for other modules
├── Http/{Controllers,Requests,Resources}/
├── Database/{migrations,seeders,Factories}/ loaded automatically
├── routes/web.php routes/api.php  web, and /api/v1 (named api.v1.*)
├── resources/js/Pages/            Inertia pages, rendered as "Catalog::Products/Index"
├── lang/ar.json                   the module's translations
└── Tests/{Feature,Unit}/ and tests/js/  run with the rest of the suite
```

## Rules (checked by tests/Feature/Core/ArchitectureTest.php)

1. A module uses another module **only** through its `Contracts`, `Events`, `Enums`, `Support` or `Data` namespaces, and only if that module is in its `requires` (directly or indirectly).
2. Controllers stay thin: transactions and business rules live in `Actions` / `Services`.
3. The core (`app/`) never imports module code. Modules extend the core through registries and hooks.
4. Optional modules (`"core": false`) can be switched off in Admin → Modules, so nothing else may break without them.

## Add a module

1. Copy `_template` to `modules/<Name>`, rename the `.stub` files to `.php` and replace `Example`.
2. Fill in `module.json`.
3. `composer dump-autoload`, then `php artisan migrate`.

Permissions in `module.json` are either a key (`"products.view"`) or `{ "key": "pos.refund", "defaults": ["manager"] }` to allow roles by default.

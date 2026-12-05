# Nuqta POS

**Self-hosted point of sale for shops, supermarkets, restaurants and pharmacies — similar to Odoo POS.**

Built on **Laravel 13, Inertia.js, Vue 3, Tailwind and MySQL**, with the same foundations as the Masmari file manager.
Arabic and English out of the box with right-to-left layout.

- Plan (Arabic): [docs/PLAN.ar.md](docs/PLAN.ar.md)
- Architecture decisions: [docs/adr/](docs/adr/)
- Modules: [modules/README.md](modules/README.md)

## Highlights

- **Modular**: every feature is a module that can be added, or switched off, without touching the rest.
- **Offline-first cashier screen** (PWA + IndexedDB) that keeps selling without internet and syncs later.
- **Design system**: tokens and components shared by every screen, light and dark, touch and keyboard.
- **Roles & permission matrix**, PIN approvals and an audit log for sensitive cashier actions.
- **Money as integers** and **stock as a ledger**, so the numbers always add up.

## Requirements

PHP 8.3+, Composer 2, MySQL 8 / MariaDB 10.6 (SQLite works for development), Node 20+ to build the front end.

## Install

```bash
composer install
cp .env.example .env
php artisan key:generate
# set the DB_* values in .env
php artisan migrate --seed
npm ci && npm run build
php artisan serve
```

Sign in with `owner@nuqta.test` / `password` and change it straight away.

## Development

```bash
php artisan test     # PHP tests
npm test             # JavaScript tests
./vendor/bin/pint    # code style
```

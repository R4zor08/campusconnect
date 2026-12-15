# CampusConnect Backend

Laravel **13** REST API for CampusConnect (PHP **8.3+**). Deploy this directory as the application root on Render.

## Quick start

```bash
cp .env.example .env
composer install
npm install
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Base API path: `/api/v1`

## Tests

```bash
php artisan test
```

## Environment

Copy `.env.example` to `.env`. Point `DB_*` at local MySQL or Railway. Never commit `.env`.

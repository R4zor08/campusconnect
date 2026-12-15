# CampusConnect

Campus portal monorepo: a **Laravel REST API** (backend) and a **Flutter** client (frontend) for campus announcements, events, schedules, notifications, and student workflows.

**Repository:** https://github.com/R4zor08/campusconnect.git

## Repository layout

```
campusconnect/
├── app/                      # Laravel application code (API)
├── bootstrap/
├── config/
├── database/                 # Migrations & seeders (MySQL schema)
├── public/                   # Laravel web root
├── resources/
├── routes/                   # api.php, web.php, console.php
├── storage/                  # Runtime storage (ignored contents)
├── tests/                    # PHPUnit API tests
├── postman/                  # API collection & local environment
├── campusconnect_mobile/     # Flutter frontend (Android / iOS / Web / desktop)
├── composer.json             # PHP dependencies (lockfile committed)
├── package.json              # Vite/Tailwind toolchain (lockfile committed)
├── .env.example              # Backend env template (copy to .env)
└── README.md
```

| Area | Path | Stack |
|------|------|--------|
| Backend API | repository root | Laravel + Sanctum + MySQL |
| Frontend app | `campusconnect_mobile/` | Flutter / Dart |

Local MySQL data stays on your machine (or Railway later). Database dumps and `.env` files are gitignored so student records and credentials are never pushed.

## Planned deployment (not configured yet)

| Layer | Target |
|-------|--------|
| Frontend (Flutter Web) | Vercel |
| Backend (Laravel API) | Render |
| Database (MySQL) | Railway |
| Source control | GitHub |

## Prerequisites

- PHP 8.2+ with Composer
- Node.js 18+ (Vite assets)
- MySQL 8+
- Flutter SDK (stable)

## Backend setup (Laravel API)

```bash
cp .env.example .env
# Edit .env: APP_KEY, DB_* for your local MySQL
composer install
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

API base URL (local): `http://127.0.0.1:8000/api/v1`

Postman collection: `postman/CampusConnect_API.postman_collection.json`  
Guide: `POSTMAN_GUIDE.md`

## Frontend setup (Flutter)

```bash
cd campusconnect_mobile
flutter pub get
flutter run
```

Default API URL is platform-aware (`lib/config.dart`). Override at build time:

```bash
flutter run --dart-define=BASE_URL=https://your-api.example.com/api/v1
```

For Flutter Web (future Vercel builds), pass the Render API URL via `--dart-define=BASE_URL=...`.

## Security notes

- Never commit `.env`, database dumps, or private uploads.
- Seed/demo passwords in tests and Postman are for **local development only**.
- Rotate any password that may have appeared in an old repository history.

## License

Project source for CampusConnect. Laravel framework components remain under the MIT license.

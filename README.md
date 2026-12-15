# CampusConnect

CampusConnect is a campus portal monorepo: a **Laravel REST API** and a **Flutter** client for announcements, events, schedules, notifications, student records, profiles, and role-based access.

**Repository:** https://github.com/R4zor08/campusconnect.git

## System features

- User registration, login, logout, and Sanctum token authentication
- Role-based access (student, faculty, admin)
- Announcements (admin write; authenticated read)
- Events and RSVP (faculty/admin write; capacity and deadline rules)
- Class schedules
- Student records CRUD with search and pagination
- Notifications and chatbot endpoints
- Flutter UI with Riverpod state, Dio API client, and Hive offline cache for students
- Flutter Web and Android targets

## Technology stack

| Layer | Technology |
|-------|------------|
| Backend | Laravel 13, PHP 8.3+, Laravel Sanctum |
| Frontend | Flutter / Dart (package name `campusconnect_mobile`) |
| Database | MySQL 8+ |
| API style | REST (`/api/v1/...`) |
| Local tooling | Composer, Node/Vite (Laravel assets), PHPUnit, Flutter test |

## Organized folder structure

```
campusconnect/
├── backend/                  # Laravel REST API (Render deploy root)
│   ├── app/                  # Controllers, models, middleware, resources
│   ├── bootstrap/
│   ├── config/
│   ├── database/             # Migrations & seeders
│   ├── public/               # Web root
│   ├── resources/
│   ├── routes/               # api.php, web.php, console.php
│   ├── storage/              # Runtime storage (contents gitignored)
│   ├── tests/                # PHPUnit (isolated SQLite in-memory)
│   ├── postman/              # API collection & local environment
│   ├── scripts/              # Read-only DB snapshot / schema helpers
│   ├── artisan
│   ├── composer.json / composer.lock
│   ├── package.json / package-lock.json
│   └── .env.example
├── frontend/                 # Flutter app (Vercel / Android root)
│   ├── lib/                  # Screens, features, services, widgets
│   ├── test/
│   ├── web/
│   ├── android/ ios/ …       # Platform runners
│   ├── pubspec.yaml / pubspec.lock
│   └── README.md
├── docs/                     # Validation & integration reports
├── .gitignore
└── README.md
```

| Package | Path | Responsibility |
|---------|------|----------------|
| Backend API | `backend/` | Auth, students, announcements, events, schedules, notifications, chatbot |
| Frontend app | `frontend/` | Flutter UI for Android, desktop, and web |

## Planned deployment architecture (not deployed yet)

| Layer | Target | Notes |
|-------|--------|-------|
| Frontend (Flutter Web) | Vercel | Deploy root: `frontend/` → `build/web` |
| Backend (Laravel API) | Render | Deploy root: `backend/` |
| Database | Railway (MySQL) | External `DB_*` env on Render |
| Version control | GitHub | This repository |
| Mobile | Flutter Android | Release APK from `frontend/` |

Phase 6 will configure production hosts. Do not commit production secrets.

## Prerequisites

- PHP 8.3+ and Composer
- Node.js 18+ (Vite assets for Laravel)
- MySQL 8+ (Railway-compatible)
- Flutter SDK (stable channel)

## Local installation

```bash
git clone https://github.com/R4zor08/campusconnect.git
cd campusconnect
```

### Environment configuration

| File / mechanism | Purpose |
|------------------|---------|
| `backend/.env` | Local secrets (gitignored) — copy from `.env.example` |
| `backend/.env.example` | Template for local / Render / Railway variables |
| Flutter `--dart-define=BASE_URL=...` | API base URL for runs and release builds |

Never commit `.env`, SQL dumps, private uploads, or API tokens.

### Backend setup

```bash
cd backend
cp .env.example .env
# Edit .env: APP_KEY, DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD
composer install
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

API base URL (local): `http://127.0.0.1:8000/api/v1`

- Postman: `backend/postman/`
- Guide: `backend/POSTMAN_GUIDE.md`

### Database setup

1. Create a MySQL database (example name: `campusconnect_db`).
2. Set `DB_*` in `backend/.env`.
3. Run `php artisan migrate --seed` from `backend/`.
4. Keep production/Railway credentials only in host secret stores.

PHPUnit uses **SQLite `:memory:`** (see `backend/phpunit.xml`) so automated tests do not modify your MySQL data.

### Frontend setup

```bash
cd frontend
flutter pub get
flutter run
```

Override API URL:

```bash
flutter run --dart-define=BASE_URL=http://127.0.0.1:8000/api/v1
flutter build web --release --dart-define=BASE_URL=https://your-api.example.com/api/v1
flutter build apk --release --dart-define=BASE_URL=https://your-api.example.com/api/v1
```

Default platform-aware URL logic lives in `frontend/lib/config.dart`.

## Testing commands

```bash
# Backend
cd backend
composer validate --no-check-publish
php artisan route:list --path=api
php artisan test

# Frontend
cd frontend
flutter analyze
flutter test
flutter build web --release --dart-define=BASE_URL=http://127.0.0.1:8000/api/v1
```

Validation evidence: `docs/SYSTEM_VALIDATION_REPORT.md`  
GitHub integration evidence: `docs/GITHUB_INTEGRATION_REPORT.md`

## Security notes

- Seed/demo passwords in tests and Postman are for **local development only**.
- Backend is on **Laravel 13** (security-supported). Keep `composer audit` clean before each production release.
- Rotate any credentials that may have appeared in older repository history or local zip backups.
- Phase 6 still requires host secrets, CORS/Sanctum domain wiring, and `APP_DEBUG=false` before public deploy.

## License

CampusConnect application source. Laravel framework components remain under the MIT license.

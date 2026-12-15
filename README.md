# CampusConnect

Campus portal monorepo with a clearly separated **Laravel REST API** and **Flutter** client.

**Repository:** https://github.com/R4zor08/campusconnect.git

## Project structure

```
campusconnect/
├── backend/                  # Laravel REST API (deploy root for Render)
│   ├── app/                  # Controllers, models, middleware, resources
│   ├── bootstrap/
│   ├── config/
│   ├── database/             # Migrations & seeders (MySQL)
│   ├── public/               # Web root
│   ├── resources/
│   ├── routes/               # api.php, web.php, console.php
│   ├── storage/              # Runtime storage (ignored contents)
│   ├── tests/                # PHPUnit
│   ├── postman/              # API collection & local environment
│   ├── artisan
│   ├── composer.json
│   ├── package.json          # Vite / Tailwind toolchain
│   └── .env.example
├── frontend/                 # Flutter app (deploy root for Vercel / Flutter Web)
│   ├── lib/                  # App source (screens, features, services)
│   ├── test/
│   ├── web/                  # Flutter Web entry
│   ├── android/ ios/ …       # Platform runners
│   ├── pubspec.yaml
│   └── pubspec.lock
├── docs/                     # Validation & project documentation
├── .gitignore
└── README.md
```

| Package | Path | Responsibility |
|---------|------|----------------|
| Backend API | `backend/` | Auth, students, announcements, events, schedules, notifications, chatbot |
| Frontend app | `frontend/` | Flutter UI for mobile, desktop, and web |

The Dart package name remains `campusconnect_mobile` (imports unchanged). The folder name is `frontend/` for deployment clarity.

## Planned deployment (not configured in this refactor)

| Layer | Target | Deploy root |
|-------|--------|-------------|
| Frontend (Flutter Web) | Vercel | `frontend/` |
| Backend (Laravel API) | Render | `backend/` |
| Database (MySQL) | Railway | external |
| Source control | GitHub | this repo |

## Prerequisites

- PHP 8.2+ and Composer
- Node.js 18+ (Vite assets for Laravel)
- MySQL 8+
- Flutter SDK (stable)

## Backend setup (`backend/`)

```bash
cd backend
cp .env.example .env
# Set APP_KEY, DB_* for local MySQL (or Railway later)
composer install
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

API base URL (local): `http://127.0.0.1:8000/api/v1`

- Postman: `backend/postman/`
- Guide: `backend/POSTMAN_GUIDE.md`

Run API tests:

```bash
cd backend
php artisan test
```

## Frontend setup (`frontend/`)

```bash
cd frontend
flutter pub get
flutter run
```

API URL is platform-aware in `frontend/lib/config.dart`. Override for production/staging:

```bash
flutter run --dart-define=BASE_URL=https://your-api.example.com/api/v1
flutter build web --dart-define=BASE_URL=https://your-api.example.com/api/v1
```

Static analysis / tests:

```bash
cd frontend
flutter analyze
flutter test
```

## Environment configuration

| File | Purpose |
|------|---------|
| `backend/.env` | Local secrets (gitignored) |
| `backend/.env.example` | Template for local / Render / Railway DB vars |
| `frontend` `--dart-define=BASE_URL` | API URL for builds (no secrets required in repo) |

Never commit `.env`, database dumps, or private uploads.

## Security notes

- Seed/demo passwords in tests and Postman are for **local development only**.
- Rotate credentials that may have appeared in older repository history.

## License

CampusConnect application source. Laravel framework components remain under the MIT license.

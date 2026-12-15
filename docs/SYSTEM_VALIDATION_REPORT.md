# CampusConnect — System Validation Report

**Branch (original):** `refactor/folder-structure`  
**Date:** 2026-12-15  
**Git commit (pre-report work base):** `77993b5`  
**Objective:** Validate reorganized monorepo before merge to `main` and Phase 5 deployment prep.  
**Deployed?** No (by design).

### Addendum — Phase 5 security upgrade (same day)

| Item | Updated status |
|------|----------------|
| Framework | **Laravel 13.46.0** on branch `phase5/laravel-upgrade-security` |
| `composer audit` | **PASSED** (0 advisories) |
| Backend tests re-run | **PASSED** (45/45) |
| Frontend tests/builds re-run | **PASSED** |
| Details | See `docs/PHASE5_SECURITY_UPGRADE_REPORT.md` |

---

## Executive summary (original Phase 4/5 structure validation)

| Area | Status |
|------|--------|
| Folder structure / monorepo layout | **PASSED** |
| Backend automated tests (isolated SQLite) | **PASSED** (45/45) |
| Frontend analyze + unit/widget tests | **PASSED** (32/32) |
| Flutter Web release build | **PASSED** |
| Flutter Android APK release build | **PASSED** |
| Live MySQL data integrity (no mutation) | **PASSED** |
| Auth / RBAC / Sanctum (via PHPUnit) | **PASSED** |
| Dependency security (`composer audit`) | **PASSED** after Phase 5 upgrade (was FAILED on Laravel 11) |
| Production deploy readiness | **Host wiring deferred to Phase 6** (framework security blocker cleared) |

Overall functional validation of the reorganized codebase: **PASSED**.  
Framework security blocker: **RESOLVED** on `phase5/laravel-upgrade-security` (Laravel 13).

---

## 1. Folder structure validation

### Layout verified

```
campusconnect/
├── backend/          # Laravel REST API (Render root)
├── frontend/         # Flutter client (Vercel / Flutter Web root)
├── docs/             # Validation & project docs
├── .gitignore
└── README.md
```

| Check | Status | Evidence |
|-------|--------|----------|
| Backend/frontend separation | **PASSED** | Independent `composer.json` / `pubspec.yaml` |
| Imports / package paths | **PASSED** | Dart package name `campusconnect_mobile` unchanged; Flutter analyze clean |
| Misplaced duplicates | **PASSED** | No leftover `campusconnect_mobile/` at repo root |
| Independent run capability | **PASSED** | Backend tests + Flutter builds run from package roots |
| Secrets not in Git | **PASSED** | `.env` gitignored; secret scan hits only local `.env` |

### Resolved during this validation

1. **PHPUnit used live MySQL** — risk of mutating real student data.  
   - **Fix:** `backend/phpunit.xml` → SQLite `:memory:`; `RefreshDatabase` on `Tests\TestCase`.
2. **MySQL-only `FIELD()` in schedules** broke isolated tests / portability.  
   - **Fix:** portable in-PHP day ordering in `ScheduleController`.
3. **Module 12 tests assumed seeded live DB.**  
   - **Fix:** create announcement/event/schedule fixtures in test `setUp`.

---

## 2. Backend validation — Laravel

| Component | Status | Notes |
|-----------|--------|-------|
| API routes | **PASSED** | 32 `/api/*` routes listed via `php artisan route:list --path=api` |
| Controllers / models | **PASSED** | Exercised by Feature tests |
| Sanctum auth | **PASSED** | Register/login/logout/logout-all/me/profile + 401 JSON |
| RBAC (`EnsureIsAdmin` / `EnsureIsFaculty`) | **PASSED** | Student blocked from announcement/event writes; admin/faculty allowed |
| Validation / error JSON | **PASSED** | 422 validation, 401 unauthenticated, 403/404/409 covered |
| Health endpoint | **PASSED** | `GET /api/v1/health` → 200 |
| `composer validate` | **PASSED** | `composer.json` valid |
| `composer audit` | **FAILED** | 59 advisories / 10 packages (includes `laravel/framework`) |
| Framework support | **FAILED** | Laravel **11.56.1** — security support ended **2026-03-12** |

### Backend test results

```
Command: cd backend && php artisan test
Result:  Tests: 45 passed (342 assertions)
DB:      sqlite :memory: (isolated; live MySQL untouched)
```

Suites: `AuthApiTest`, `CampusConnectApiTest`, `Module12CheckpointsTest`, `StudentApiTest`, example unit/feature.

---

## 3. Frontend validation — Flutter

| Component | Status | Notes |
|-----------|--------|-------|
| Screens / navigation / go_router | **PASSED** | Widget tests cover splash, login, register, profile, app route |
| Riverpod | **PASSED** | Student provider tests (pagination, search, CRUD optimistic UI) |
| Dio API client | **PASSED** | Repository tests + auth interceptors covered |
| Hive student cache | **PASSED** | Offline cache / rollback behavior in repository tests |
| Loading / empty / error states | **PASSED** | Provider + widget coverage |
| Responsive layouts (device matrix) | **NOT TESTED** | No device-lab run; Web + Android release builds succeeded |
| UI/UX preservation | **PASSED** | No UI redesign performed |

### Frontend commands

| Command | Status | Result |
|---------|--------|--------|
| `flutter doctor` | **PASSED** | No issues found (Flutter 3.47.8 stable) |
| `flutter pub get` | **PASSED** | Dependencies resolved |
| `flutter analyze` | **PASSED** | No issues found |
| `flutter test` | **PASSED** | 32 passed |
| `flutter build web --release` | **PASSED** | `frontend/build/web` produced |
| `flutter build apk --release` | **PASSED** | `app-release.apk` ≈ 55.8 MB |

**Non-blocking warning:** tree-shaker notes missing `CupertinoIcons` font family (Material icons OK). Optional: add `cupertino_icons` dependency later.

---

## 4. Database validation — MySQL

**Live database:** `campusconnect_db` @ `127.0.0.1`  
**Policy:** no reset/truncate/delete of existing records. Automated tests use isolated SQLite.

### Row-count integrity (read-only snapshot)

| Table | Before tests | After tests |
|-------|--------------|-------------|
| users | 11 | 11 |
| students | 27 | 27 |
| announcements | 5 | 5 |
| events | 3 | 3 |
| event_rsvps | 4 | 4 |
| schedules | 7 | 7 |
| notifications | 10 | 10 |
| chatbot_messages | 0 | 0 |
| personal_access_tokens | 1 | 1 |

**Status:** **PASSED** — counts unchanged.

### Foreign keys (information_schema)

| FK | Status |
|----|--------|
| announcements.user_id → users.id | **PASSED** |
| events.user_id → users.id | **PASSED** |
| event_rsvps.event_id → events.id | **PASSED** |
| event_rsvps.user_id → users.id | **PASSED** |
| schedules.user_id → users.id | **PASSED** |
| notifications.user_id → users.id | **PASSED** |
| chatbot_messages.user_id → users.id | **PASSED** |

`fk_count=7`. Migrations + Eloquent relationships align. CRUD covered by Feature tests against SQLite schema clones of migrations.

---

## 5. Functionality testing matrix

| Module / capability | Status | How verified |
|---------------------|--------|--------------|
| Registration / login / logout / logout-all | **PASSED** | AuthApiTest |
| Authz + Sanctum tokens | **PASSED** | Auth + Module12 + Student tests |
| Announcements CRUD + filters + pin | **PASSED** | CampusConnect + Module12 |
| Events + RSVP + capacity/deadline | **PASSED** | CampusConnect + Module12 |
| Schedules + day filter + ordering | **PASSED** | CampusConnect + Module12 |
| Notifications lifecycle + IDOR protection | **PASSED** | CampusConnect + Module12 |
| Chatbot + history | **PASSED** | CampusConnect + Module12 |
| Students CRUD + search + pagination | **PASSED** | StudentApiTest + Flutter provider tests |
| Profile update | **PASSED** | AuthApiTest + Flutter profile widgets |
| Local caching (Hive) | **PASSED** | Flutter repository tests |
| Health check | **PASSED** | CampusConnectApiTest |
| End-to-end UI against live API (manual device) | **NOT TESTED** | Requires running `artisan serve` + interactive app session |
| Desktop/tablet responsive visual QA | **NOT TESTED** | No device lab |

---

## 6. Security audit

| Check | Status | Finding |
|-------|--------|---------|
| Hardcoded secrets in source | **PASSED** | Only local `backend/.env` contains `APP_KEY` / `DB_PASSWORD` (gitignored) |
| Env templates | **PASSED** | `backend/.env.example` has empty secrets |
| Password hashing | **PASSED** | bcrypt `$2y$`; `password` hidden on User model; `Hash::make` on register |
| Token handling | **PASSED** | Sanctum Bearer; logout deletes token; login revokes prior tokens |
| Unauthorized API access | **PASSED** | Protected routes return 401 JSON |
| RBAC enforcement | **PASSED** | 403 for student write on admin/faculty routes |
| CORS | **PASSED** | Laravel 11 default `HandleCors` middleware active; no custom wide-open config file |
| Student data protection | **PASSED** | Auth required for student CRUD; IDOR checks in notification tests |
| `composer audit` | **FAILED** | 59 advisories across 10 packages including `laravel/framework` (high included) |
| Laravel security support | **FAILED** | Laravel 11 security fixes ended 2026-03-12; Composer blocks clean in-major upgrades for several advisories |

### Resolved security-related items

- Isolated test DB so automated suites cannot corrupt production-like local MySQL.
- Confirmed `.env` not tracked.

### Not resolved (Phase 5 blockers)

1. **Upgrade Laravel 11 → 12 or 13** before public production (EOL + open advisories).  
2. Rotate any credentials that may have appeared in older deleted GitHub history / zip backups.  
3. Replace seed/demo passwords before production.  
4. Configure production CORS / `SANCTUM_STATELESS_DOMAINS` for the real Vercel origin.  
5. Set `APP_DEBUG=false`, strong `APP_KEY`, Railway DB SSL as required by host.

---

## 7. Performance and compatibility

| Check | Status | Notes |
|-------|--------|-------|
| N+1 / query efficiency | **NOT TESTED** | No query log profiling run |
| Unnecessary API chatter | **NOT TESTED** | Needs runtime instrumentation |
| Flutter rebuild / memory | **NOT TESTED** | No DevTools timeline |
| Web build size / load | **PASSED** (build only) | Release web artifact produced; runtime Lighthouse **NOT TESTED** |
| Android compatibility | **PASSED** (build) | Release APK produced; device install **NOT TESTED** |
| Browser compatibility | **BLOCKED** / **NOT TESTED** | Needs manual Chrome/Edge session against live API |
| Dependency compatibility | **PASSED** (runtime) | PHP 8.3.33 + Laravel 11.56.1 + Flutter 3.47.8 operate locally |

---

## 8. Automated command evidence

### Laravel (`backend/`)

| Command | Exit | Status |
|---------|------|--------|
| `composer validate --no-check-publish` | 0 | **PASSED** |
| `composer audit` | 1 | **FAILED** (advisories present) |
| `php artisan route:list --path=api` | 0 | **PASSED** |
| `php artisan test` (after isolation fixes) | 0 | **PASSED** (45) |
| `php scripts/db_snapshot.php` | 0 | **PASSED** |
| `php scripts/schema_fks.php` | 0 | **PASSED** |

### Flutter (`frontend/`)

| Command | Exit | Status |
|---------|------|--------|
| `flutter doctor` | 0 | **PASSED** |
| `flutter pub get` | 0 | **PASSED** |
| `flutter analyze` | 0 | **PASSED** |
| `flutter test` | 0 | **PASSED** (32) |
| `flutter build web --release` | 0 | **PASSED** |
| `flutter build apk --release` | 0 | **PASSED** (~55.8 MB APK) |

---

## 9. Deployment compatibility (not deployed)

| Target | Fit | Required production config (not applied) | Status |
|--------|-----|------------------------------------------|--------|
| GitHub | Monorepo ready | Protect `main`; PR from this branch | **PASSED** |
| Render (Laravel) | Root dir = `backend/` | `composer install --no-dev`, `php artisan migrate --force`, env secrets, PHP 8.2+ | **PASSED** (structure) |
| Vercel (Flutter Web) | Root dir = `frontend/` | Build: `flutter build web --release --dart-define=BASE_URL=...`; output `build/web` | **PASSED** (structure + build) |
| Railway (MySQL) | External DB | Set `DB_*` on Render; run migrations; do not commit dumps | **PASSED** (compatible) |

**Deploy blockers before go-live:** Laravel EOL upgrade, production env hardening, CORS/Sanctum domains, HTTPS API URL in Flutter `--dart-define`, Render/Vercel/Railway project wiring.

---

## 10. Issues tracker

### Identified → resolved this session

| Issue | Resolution | Files |
|-------|------------|-------|
| PHPUnit hit live MySQL | SQLite `:memory:` + `RefreshDatabase` | `backend/phpunit.xml`, `backend/tests/TestCase.php`, feature tests |
| `FIELD()` MySQL-only schedule sort | Portable collection sort | `backend/app/Http/Controllers/Api/V1/ScheduleController.php` |
| Module12 empty lists on isolated DB | Fixtures in `setUp` | `backend/tests/Feature/Module12CheckpointsTest.php` |
| Need read-only DB evidence | Snapshot + FK scripts | `backend/scripts/db_snapshot.php`, `backend/scripts/schema_fks.php` |

### Remaining / blockers

| Issue | Severity | Status |
|-------|----------|--------|
| Laravel 11 past security EOL; `composer audit` failing | **High** | **FAILED** / Phase 5 upgrade |
| No manual E2E against live API on device/browser | Medium | **NOT TESTED** |
| Responsive visual QA | Low | **NOT TESTED** |
| CupertinoIcons font warning on builds | Low | Non-blocking |
| Production host configs unset | Medium | **BLOCKED** (intentional) |

---

## 11. Modified files (this validation)

- `backend/phpunit.xml`
- `backend/tests/TestCase.php`
- `backend/tests/Feature/AuthApiTest.php`
- `backend/tests/Feature/CampusConnectApiTest.php`
- `backend/tests/Feature/Module12CheckpointsTest.php`
- `backend/tests/Feature/StudentApiTest.php`
- `backend/app/Http/Controllers/Api/V1/ScheduleController.php`
- `backend/scripts/db_snapshot.php` (new)
- `backend/scripts/schema_fks.php` (new)
- `docs/SYSTEM_VALIDATION_REPORT.md` (new)

---

## 12. Recommendations for Phase 5

1. **Upgrade Laravel** to a supported major (12 or 13) and re-run `composer audit` until clean.  
2. Merge `refactor/folder-structure` to `main` only after reviewing this report and the Laravel upgrade plan.  
3. Provision Railway MySQL + Render API + Vercel Flutter Web; wire secrets via host dashboards only.  
4. Build frontend with production API URL:  
   `flutter build web --release --dart-define=BASE_URL=https://<render-host>/api/v1`  
5. Set `APP_DEBUG=false`, rotate DB password / `APP_KEY`, restrict CORS to the Vercel domain.  
6. Add a short manual E2E checklist (login → announcements → events RSVP → schedule → students → logout) on Chrome and one Android device.  
7. Keep PHPUnit on SQLite `:memory:` in CI so GitHub Actions never touch Railway data.

---

## 13. Sign-off classification (components)

| Component | Classification |
|-----------|----------------|
| Monorepo structure | **PASSED** |
| Backend API functionality (automated) | **PASSED** |
| Frontend automated tests | **PASSED** |
| Flutter Web build | **PASSED** |
| Android APK build | **PASSED** |
| Live MySQL integrity | **PASSED** |
| Security (app-level auth/RBAC/secrets hygiene) | **PASSED** |
| Security (framework/dependency support) | **FAILED** |
| Manual E2E / responsive QA | **NOT TESTED** |
| Production deployment | **BLOCKED** (not attempted; EOL + missing host config) |

**Ready for Phase 5 planning:** Yes (structure + functional automation green).  
**Ready for public production deploy:** No — complete Laravel upgrade and host hardening first.

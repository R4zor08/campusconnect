# CampusConnect — Deployment Readiness (Phase 6 prep)

**Status:** Not deployed. Framework security upgrade complete on `phase5/laravel-upgrade-security`.

## Target architecture (unchanged)

| Layer | Platform | App root / artifact |
|-------|----------|---------------------|
| Frontend (Flutter Web) | Vercel | `frontend/` → `build/web` |
| Backend (Laravel API) | Render | `backend/` |
| Database | Railway MySQL | External `DB_*` |
| VCS | GitHub | `R4zor08/campusconnect` |
| Mobile | Flutter Android | `frontend` release APK |

## Backend (Render) checklist

- [ ] PHP **8.3+** runtime
- [ ] Build: `composer install --no-dev --optimize-autoloader`
- [ ] Start: `php artisan serve` or PHP-FPM / Octane equivalent per Render plan
- [ ] `php artisan migrate --force` on release
- [ ] Secrets: `APP_KEY`, `APP_URL`, `APP_DEBUG=false`, `DB_*`, `SANCTUM_STATELESS_DOMAINS`
- [ ] CORS / Sanctum domains include the Vercel origin

## Frontend (Vercel) checklist

- [ ] Install Flutter in build image / use community Flutter Vercel builder
- [ ] `flutter build web --release --dart-define=BASE_URL=https://<render-host>/api/v1`
- [ ] Publish directory: `build/web`
- [ ] Confirm HTTPS API reachability and CORS

## Database (Railway) checklist

- [x] Provision MySQL (public TCP proxy + database `campusconnect_db`; original `railway` DB retained)
- [x] Credentials in gitignored `backend/.env.railway` (local `.env` unchanged)
- [x] Verified TLS: MySQL auto-generated CA pinned; `MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=true`
- [x] Server identity: `DB_HOST` = MySQL server cert CN; OS hosts maps CN → proxy IP
- [x] Probe `php scripts/verify_railway_db.php` → `status=OK` / `tls_active=yes`
- [x] `php artisan migrate --env=railway --force` — **12/12 Ran**
- [ ] Copy `DB_*` + TLS settings into Render host secrets (never commit)
- [ ] Never point PHPUnit at Railway

## Phase 8 readiness (Railway DB)

| Gate | Status |
|------|--------|
| Railway reachable over TLS with CA verification | **GO** |
| Cloud DB name `campusconnect_db` (matches local name) | **GO** |
| Schema migrations applied (12/12) on `campusconnect_db` | **GO** |
| Original Railway `railway` database retained (not deleted) | **GO** |
| Local MySQL preserved | **GO** |
| Secrets not committed | **GO** |
| Render API + Vercel web wired to Railway | **NO-GO** (next) |
| Production `APP_DEBUG=false` / Sanctum domains on host | **NO-GO** (next) |
| Host/dashboard: set `MYSQLDATABASE` / `DB_DATABASE=campusconnect_db` | **Required** |

## Go / no-go

| Gate | Status |
|------|--------|
| Laravel supported + clean `composer audit` | **GO** (on Phase 5 branch) |
| Automated tests green | **GO** |
| Hosts provisioned | **NO-GO** (Phase 6) |
| Production secrets + DEBUG off | **NO-GO** (Phase 6) |
| Optional Android device E2E | Recommended before store release |

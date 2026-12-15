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

- [ ] Provision MySQL
- [ ] Copy connection vars to Render (never commit)
- [ ] Optional TLS CA path if required by Railway
- [ ] Run migrations once; never point PHPUnit at Railway

## Go / no-go

| Gate | Status |
|------|--------|
| Laravel supported + clean `composer audit` | **GO** (on Phase 5 branch) |
| Automated tests green | **GO** |
| Hosts provisioned | **NO-GO** (Phase 6) |
| Production secrets + DEBUG off | **NO-GO** (Phase 6) |
| Optional Android device E2E | Recommended before store release |

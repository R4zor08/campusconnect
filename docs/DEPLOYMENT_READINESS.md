# CampusConnect — Deployment Readiness

**Status:** Backend prepared for Render (not deployed). Railway MySQL `campusconnect_db` verified.

## Target architecture

| Layer | Platform | App root / artifact |
|-------|----------|---------------------|
| Frontend (Flutter Web) | Vercel | `frontend/` → `build/web` |
| Backend (Laravel API) | Render | `backend/` Docker (`render.yaml`) |
| Database | Railway MySQL | `campusconnect_db` |
| VCS | GitHub | `R4zor08/campusconnect` |
| Mobile | Flutter Android | `frontend` release APK |

## Backend (Render) — exact settings

| Setting | Value |
|---------|--------|
| Service type | Web |
| Runtime | Docker |
| Root / context | `backend/` |
| Dockerfile | `backend/Dockerfile` |
| Blueprint | `render.yaml` (`autoDeploy: false`) |
| Region (blueprint) | `singapore` (change if preferred) |
| Plan | Free (upgrade as needed) |
| Health check path | `/up` (also `/api/v1/health`) |
| Auto-deploy | **Off** until approved |

### Required environment variables (Render dashboard)

| Key | Value / notes |
|-----|----------------|
| `APP_NAME` | `CampusConnect` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | `php artisan key:generate --show` (unique prod key; **secret**) |
| `APP_URL` | `https://<your-service>.onrender.com` |
| `LOG_CHANNEL` | `stderr` |
| `LOG_LEVEL` | `info` |
| `DB_CONNECTION` | `mysql` |
| `DB_HOST` | MySQL server cert CN: `MySQL_Server_9.7.4_Auto_Generated_Server_Certificate` |
| `DB_PORT` | `22639` |
| `DB_DATABASE` | `campusconnect_db` |
| `DB_USERNAME` | Railway MySQL user (**secret**) |
| `DB_PASSWORD` | Railway MySQL password (**secret**) |
| `RAILWAY_MYSQL_PROXY_HOST` | `interchange.proxy.rlwy.net` |
| `RAILWAY_MYSQL_PROXY_PORT` | `22639` |
| `MYSQL_ATTR_SSL_CA` | `/var/www/html/certs/railway-mysql-ca.pem` |
| `MYSQL_ATTR_SSL_VERIFY_SERVER_CERT` | `true` |
| `SESSION_DRIVER` | `database` |
| `CACHE_STORE` | `database` |
| `QUEUE_CONNECTION` | `database` |
| `TRUSTED_PROXIES` | `*` |
| `SANCTUM_STATEFUL_DOMAINS` | Vercel host(s), no scheme (optional for bearer-only clients) |
| `CORS_ALLOWED_ORIGINS` | `https://<vercel-app>` (comma-separated) |

TLS on Linux/Render: `docker/entrypoint.sh` resolves `RAILWAY_MYSQL_PROXY_HOST` at **each start** and maps `DB_HOST` (cert CN) in `/etc/hosts`. Certificate + hostname verification stay enabled; no fixed proxy IP.

Schema is already migrated on Railway — do **not** re-run destructive DB ops. Optional no-op release command: `php artisan migrate --force`.

## Database (Railway) checklist

- [x] Database `campusconnect_db` (original `railway` retained)
- [x] 12 migrations / 17 tables / 7 FKs
- [x] Verified TLS with pinned CA + cert CN identity
- [x] Public CA copied to `backend/certs/railway-mysql-ca.pem` for containers
- [ ] Paste secrets into Render only (never commit)

## Security posture

| Item | Status |
|------|--------|
| Laravel `^13` / PHP `^8.3` | Supported |
| `APP_DEBUG=false` in production env | Required on Render |
| Sanctum API tokens | Configured (`auth:sanctum`) |
| CORS | `config/cors.php` via `CORS_ALLOWED_ORIGINS` |
| Trusted proxies | `TRUSTED_PROXIES` for Render TLS termination |
| Composer audit | Run before each release |

## Remaining blockers (do not deploy until cleared)

1. Create Render web service from `render.yaml` / Docker and set all secrets above.
2. Generate a **new** production `APP_KEY` (do not reuse local).
3. Set `APP_URL`, `CORS_ALLOWED_ORIGINS`, and Sanctum domains to the real Vercel URL.
4. Confirm Flutter Web `BASE_URL` points at `https://<render>/api/v1`.
5. Smoke-test `/up` and `/api/v1/health` after first deploy (deploy not done in this phase).
6. Keep PHPUnit on SQLite `:memory:` — never point CI at Railway.

## Go / no-go

| Gate | Status |
|------|--------|
| Dockerfile + `render.yaml` + health `/up` | **GO** (artifacts ready) |
| Railway `campusconnect_db` + verified TLS model for Linux | **GO** |
| Local DB / migrations preserved | **GO** |
| Render service live + secrets applied | **NO-GO** |
| Vercel frontend wired | **NO-GO** |
| Production smoke test | **NO-GO** |

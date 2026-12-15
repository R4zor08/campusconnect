# CampusConnect — Deployment Readiness

**Status:** Render service live at `https://campusconnect-api-wjga.onrender.com`.  
Phase 8: public health **PASS**; Render→Railway MySQL / Sanctum DB auth **FAIL** (see `PHASE8_VERIFICATION_REPORT.md`).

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
| Blueprint | `render.yaml` (`autoDeployTrigger: commit`) |
| Region (blueprint) | `singapore` (change if preferred) |
| Plan | Free (upgrade as needed) |
| Health check path | `/up` (also `/api/v1/health`, `/api/v1/health/ready`) |
| Live URL | `https://campusconnect-api-wjga.onrender.com` |
| Auto-deploy | On commit to linked branch |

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

TLS on Linux/Render: `docker/run_proxy.sh` supervises `docker/mysql_ssl_proxy.php` (MySQL SSLRequest + TLS with `verify_peer` + `peer_name=<cert CN>` against `certs/railway-mysql-ca.pem`). Entrypoint starts the proxy in the background, then immediately `exec`s `php artisan serve` on `0.0.0.0:${PORT:-10000}` so `/up` is DB-independent and answers within seconds. Laravel uses loopback `127.0.0.1:3307` (cleartext local hop only). Railway certificate + hostname verification stay enabled. (`GET /api/v1/health/ready` returns `ok|dns|auth|tls|network|…`.)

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

## Remaining blockers (Phase 8 → 9)

1. Fix Render env so MySQL TLS identity mapping works (`DB_HOST` = cert CN + `RAILWAY_MYSQL_PROXY_HOST`).
2. Redeploy after env/image fixes; confirm logs show `railway-tls-hosts: OK`.
3. Confirm `GET /api/v1/health/ready` → 200 and Sanctum register/login succeed.
4. Set `CORS_ALLOWED_ORIGINS` / Sanctum domains to the real Vercel URL.
5. Point Flutter Web `BASE_URL` at `https://campusconnect-api-wjga.onrender.com/api/v1`.
6. Keep PHPUnit on SQLite `:memory:` — never point CI at Railway.

## Go / no-go

| Gate | Status |
|------|--------|
| Dockerfile + `render.yaml` + health `/up` | **GO** |
| Railway `campusconnect_db` + local verified TLS | **GO** |
| Render service publicly reachable | **GO** |
| Render → Railway MySQL + Sanctum auth | **NO-GO** |
| Vercel frontend wired | **NO-GO** |
| Phase 9 start | **NO-GO** |

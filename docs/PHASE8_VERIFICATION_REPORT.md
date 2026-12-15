# Phase 8 Verification Report — Render API

**Date:** 2026-12-15 (UTC)  
**Target:** https://campusconnect-api-wjga.onrender.com  
**Method:** Read-only probes + disposable Sanctum register/login attempts; no credential disclosure; local MySQL untouched.

## Summary

| Area | Result |
|------|--------|
| Public health (`/up`, `/api/v1/health`) | **PASS** |
| CORS preflight | **PASS** (`access-control-allow-origin` present) |
| Sanctum anonymous rejection | **PASS** (`GET /api/v1/auth/me` → 401) |
| `APP_DEBUG` leak check | **PASS** (404 JSON without stack traces) |
| Render → Railway MySQL (register/login/lists) | **FAIL** (HTTP 500) |
| Local TLS-verified Railway probe | **PASS** (`campusconnect_db`, cipher present) |
| Overall Phase 8 | **FAIL** (blocked on cloud DB path) |

## Evidence (non-sensitive)

- `GET /up` → 200  
- `GET /api/v1/health` → 200  
  `{"success":true,"message":"CampusConnect API is running.","version":"1.0.0",...}`  
- Runtime header: `X-Powered-By: PHP/8.3.37`, `x-render-origin-server: Render`  
- `GET /api/v1/auth/me` (no token) → 401  
- `POST /api/v1/auth/register` → 500 `{"message":"Server Error"}`  
- `POST /api/v1/auth/login` → 500  
- Local `php scripts/verify_railway_db.php` → `status=OK`, `tls_active=yes`, DB `campusconnect_db`

Interpretation: the web process is up, but **any endpoint that needs MySQL fails**. Railway itself accepts verified TLS from this workstation, so the defect is on the **Render service configuration / TLS hosts mapping / secrets**, not the Railway schema.

## Likely Render blockers (check dashboard logs)

1. `DB_HOST` must be the MySQL cert CN  
   `MySQL_Server_9.7.4_Auto_Generated_Server_Certificate`  
   **not** `interchange.proxy.rlwy.net`
2. `RAILWAY_MYSQL_PROXY_HOST=interchange.proxy.rlwy.net` must be set so `docker/entrypoint.sh` can map CN → live proxy IP
3. `MYSQL_ATTR_SSL_CA=/var/www/html/certs/railway-mysql-ca.pem`  
   `MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=true`
4. `DB_DATABASE=campusconnect_db` with correct `DB_USERNAME` / `DB_PASSWORD`
5. Confirm deploy logs contain: `railway-tls-hosts: OK ...`
6. After fixing env, **redeploy** so entrypoint + image CA apply

## Follow-up shipped in repo (needs redeploy to appear live)

- `GET /api/v1/health/ready` — returns 200/`database=ok` or 503/`database=unavailable` (no secrets)
- Hardened `docker/entrypoint.sh` mapping + misconfig warnings

## Phase 9 readiness

| Gate | Status |
|------|--------|
| Render service URL live | **GO** |
| Public health + Sanctum anon guard | **GO** |
| Production DB via Render (Sanctum auth / CRUD) | **NO-GO** |
| Vercel frontend wiring | **NO-GO** |
| End-to-end user smoke on prod data path | **NO-GO** |

**Verdict:** Phase 9 is **not ready** until `/api/v1/health/ready` is 200 and Sanctum register/login succeed against Railway `campusconnect_db`.

# Phase 8 Verification Report — Render API

**Date:** 2026-12-15 (updated)  
**Target:** https://campusconnect-api-wjga.onrender.com  
**Method:** Read-only probes + disposable Sanctum register attempts; no credential disclosure; existing Railway data not mutated beyond disposable `@example.com` users.

## Summary

| Area | Result |
|------|--------|
| Public health (`/up`, `/api/v1/health`) | **PASS** when service is up (commit reported in JSON) |
| `render.yaml` `autoDeployTrigger: commit` | **Synced in repo** (pushed to `main`) |
| Local Railway TLS (CA + cert CN verify) | **PASS** |
| Local MySQL TLS proxy (verified upstream) | **PASS** (`scripts/test_mysql_ssl_proxy.php`) |
| Render → Railway via proxy (live) | **Blocked on deploy lag** — live instance stuck on `eb368cb` while `main` is at newer commits |
| Sanctum register/login on Render | **Pending** until latest `main` is running |
| Overall Phase 8 | **FAIL** until live commit ≥ `4c96415` and `/api/v1/health/ready` → `database=ok` |

## What was fixed on `main`

1. **`docker/mysql_ssl_proxy.php`** — MySQL SSLRequest + TLS with `verify_peer` / `peer_name=<cert CN>` against `certs/railway-mysql-ca.pem`; dual handshake; `caching_sha2` fast-auth (`0x01 0x03`) handled correctly; post-auth command seq reset to 0; resultset relay; advertise MySQL `8.4.0-proxy` so Laravel does not set removed `NO_AUTO_CREATE_USER`.
2. **`config/database.php`** — explicit MySQL 8+/9 `modes` without `NO_AUTO_CREATE_USER`.
3. **`docker/entrypoint.sh`** — start proxy, point Laravel at `127.0.0.1:3307`, clear PDO SSL attrs for the local hop only (upstream still verified).
4. **`render.yaml`** — `autoDeployTrigger: commit` preserved with other env keys.

## Live evidence (non-sensitive)

- Commit reported by live `/api/v1/health` while debugging: `eb368cb` (sql_mode fix live).
- On that build, readiness first failed with MySQL **1231** (`sql_mode` / `NO_AUTO_CREATE_USER`) — fixed on `main`.
- After that, `/api/v1/health/ready` **hung** (0-byte timeout) because upstream TLS ran before the local greeting, wedging `php artisan serve`.
- Follow-up commits `24eeb24` / `4c96415` greet locally first, resolve Railway over IPv4 A records, and remove blocking boot smoke tests — **not yet observed on the live hostname**.

## Required operator action if Auto-Deploy stalled

In Render Dashboard → `campusconnect-api` → **Manual Deploy** → deploy latest `main` (`4c96415` or newer). Confirm Auto-Deploy is **On Commit** and Blueprint matches `render.yaml`.

## Retest checklist after new deploy

1. `GET /api/v1/health` → `commit` matches latest `main` (7-char SHA).
2. `GET /api/v1/health/ready` → `200` and `database=ok`.
3. `php backend/scripts/phase8_live_verify.php` → `phase8_status=PASS`.
4. Local Railway probe still shows TLS cipher (no verify-off).

## Phase 9 readiness

| Gate | Status |
|------|--------|
| Render URL live | **GO** |
| Public health + Sanctum anon guard | **GO** when not 502 |
| Production DB via Render (Sanctum / CRUD) | **NO-GO** until ready=ok on latest commit |
| Vercel frontend wiring | **NO-GO** |

**Verdict:** Phase 9 remains blocked until the live service runs the hang/sql_mode proxy fixes and `/api/v1/health/ready` returns `database=ok`.

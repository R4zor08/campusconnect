# Phase 8 Verification Report — Render API

**Date:** 2026-12-16  
**Target:** https://campusconnect-api-wjga.onrender.com  
**Live commit:** `fc9fc02`  
**Method:** `php backend/scripts/phase8_live_verify.php` — disposable Sanctum user (`phase8.verify.*@example.com`); Railway TLS verify on; test user + tokens removed after checks; no secrets printed; existing Railway data preserved.

## Summary

| Area | Result |
|------|--------|
| `GET /up` | **PASS** (HTTP 200) |
| `GET /api/v1/health` | **PASS** (`success=true`, `commit=fc9fc02`) |
| `GET /api/v1/health/ready` | **PASS** (`database=ok`) |
| Upstream Railway TLS (CA + cert verify) | **PASS** (`Ssl_cipher=TLS_AES_128_GCM_SHA256`) |
| Sanctum rejects anonymous `/auth/me` | **PASS** (401) |
| Sanctum register → me → logout | **PASS** |
| Sanctum login → me → logout | **PASS** |
| Authenticated `GET /announcements` | **PASS** |
| Render writes reach `campusconnect_db` | **PASS** |
| Disposable test user cleanup | **PASS** (removed) |
| `render.yaml` `autoDeployTrigger: commit` | **Synced** |
| **Overall Phase 8** | **PASS — COMPLETE** |

## Live evidence (non-sensitive)

```
base=https://campusconnect-api-wjga.onrender.com
check_health_up=PASS status=200
check_health_api=PASS status=200
check_health_ready=PASS status=200 body_database=ok
check_sanctum_rejects_anon=PASS status=401
check_auth_register=PASS status=201 token_present=yes
check_auth_me=PASS status=200 email_match=yes
check_api_announcements=PASS status=200
check_auth_logout=PASS status=200
check_auth_login=PASS status=200 token_present=yes
check_auth_me_after_login=PASS status=200
check_auth_logout_after_login=PASS status=200
live_commit=fc9fc02 expected=fc9fc02 check=PASS
railway_db=campusconnect_db
railway_tls_cipher=TLS_AES_128_GCM_SHA256
railway_user_persisted=yes
railway_user_cleanup=removed
check_render_writes_railway=PASS
check_railway_tls_verify=PASS
check_railway_cleanup=PASS
phase8_status=PASS
credentials_printed=no
```

## Boot / TLS stack on `fc9fc02` (reference)

1. **`docker/entrypoint.sh`** — supervised MySQL TLS proxy in background (bounded ≤2s wait); HTTP `exec` immediately on `0.0.0.0:${PORT:-10000}`; empty `MYSQL_ATTR_SSL_CA` for cleartext loopback only.
2. **`docker/mysql_ssl_proxy.php`** — upstream SSLRequest + TLS with `verify_peer` / `peer_name=<cert CN>`; `COM_STMT_PREPARE` / execute relay; probe disconnects logged quietly.
3. **`PHP_CLI_SERVER_WORKERS=4`** — keeps `/up` responsive if a DB worker blocks.

## Phase 9 readiness

| Gate | Status |
|------|--------|
| Render URL live | **GO** |
| Public health + Sanctum auth on production DB | **GO** |
| Railway TLS verify (no verify-off) | **GO** |
| Vercel frontend wiring | **NO-GO** (Phase 9+) |

**Verdict:** Phase 8 is **complete**. Production API on `fc9fc02` is verified; no redeploy required from this verification.

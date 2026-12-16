# CampusConnect — Full System Migration and Validation Report

**Date:** 2026-12-16  
**Branch:** `main`  
**Objective:** Non-destructive local → Railway MySQL merge; role/account hardening; Student / Faculty / Admin feature matrix; automated validation; commit + Auto-Deploy verification.  
**Credentials:** Not included in this report.

---

## Executive summary

| Area | Result |
|------|--------|
| Pre-migration backups (local + Railway) | **PASSED** |
| Schema/inventory + dry-run | **PASSED** (1 soft conflict resolved by keeping Railway) |
| Non-destructive APPLY merge | **PASSED** (`migrate_status=PASS`) |
| Post-merge integrity (counts, FKs, duplicates) | **PASSED** |
| Account / role API rules | **PASSED** (PHPUnit `RolePolicyApiTest`) |
| Laravel Feature tests | **PASSED** (51 tests, 356 assertions) |
| `composer audit` | **PASSED** (0 advisories) |
| Flutter analyze | **PASSED** (no issues) |
| Flutter tests | **PASSED** (32/32) |
| Flutter Web release build | **PASSED** (`BASE_URL=https://campusconnect-api-wjga.onrender.com/api/v1`) |
| Flutter APK release build | **PASSED** (same `BASE_URL`, `DEMO_MODE=false`) |
| Live Render `/up` + `/api/v1/health` + `/ready` (pre-push baseline) | **PASSED** on commit `fab0b47` |
| Full manual every-screen / every-button E2E | **NOT CLAIMED** — see blockers |
| Faculty/Admin write UIs for announcements & events | **PARTIAL** — API exists; Flutter create/edit UIs missing |
| Schedule write API | **MISSING** — read-only only |
| Chatbot mobile UI | **MISSING** — API only |

Overall: **data migration and auth/role backend are production-ready**; **client write coverage for staff announcement/event management remains incomplete**.

---

## 1. Data migration

### 1.1 Source / destination

| Item | Value |
|------|-------|
| Source | Local MySQL `campusconnect_db` |
| Destination | Railway MySQL `campusconnect_db` |
| Tool | `backend/scripts/full_migrate_local_to_railway.php` |
| Policy | Insert-only merge by stable keys (email, student_number, natural content keys); never overwrite; skip sessions/tokens/cache/jobs/password_reset |

### 1.2 Backups (before write)

| File | Approx size | Notes |
|------|-------------|-------|
| `backend/storage/backups/local_20261215_232900.sql` | 50,994 bytes | Local snapshot |
| `backend/storage/backups/railway_20261215_232900.sql` | 45,212 bytes | Railway pre-APPLY |
| Earlier Railway snapshot | `railway_backup_20261215_230010.sql` | Role-account migrate era |

Backups are gitignored under `backend/storage/backups/`.

### 1.3 Pre-merge inventory

| Table | Local | Railway (before APPLY) | Migrated? |
|-------|------:|-----------------------:|-----------|
| users | 11 | 4 | Yes |
| students | 27 | 1 | Yes |
| announcements | 5 | 5 | Yes (dedupe) |
| events | 3 | 3 | Yes (dedupe) |
| event_rsvps | 4 | 0 | Yes |
| schedules | 7 | 7 | Yes (dedupe) |
| notifications | 10 | 10 | Yes (dedupe) |
| chatbot_messages | 0 | 0 | Yes |
| sessions | 0 | 14 | **Skipped** |
| personal_access_tokens | 1 | 0 | **Skipped** |
| cache / cache_locks | 0 | 0 | **Skipped** |
| jobs / job_batches / failed_jobs | 0 | 0 | **Skipped** |
| password_reset_tokens | 0 | 0 | **Skipped** |
| migrations | 12 | 12 | **Skipped** (schema already aligned) |

### 1.4 Dry-run / conflicts

| Metric | Value |
|--------|-------|
| users to insert | 8 (3 identical by email skipped) |
| students to insert | 26 |
| Soft conflicts | 1 |
| Conflict | `students.student_number` collision (`23-01172`): local and Railway rows map to **different emails** |
| Resolution | `keep_railway_skip_local` (no delete/overwrite) |
| Hard STOP requiring manual delete/overwrite | None after soft resolution |

### 1.5 APPLY results

| Metric | Value |
|--------|-------|
| Status | `migrate_status=PASS` |
| Users inserted | 8 (faculty ×3, student ×5; emails masked in logs) |
| Students inserted | 26 |
| Announcements / events / schedules / notifications inserted | 0 (already present / identical) |
| RSVPs inserted | 4 |
| Chatbot messages inserted | 0 |

### 1.6 Post-merge Railway counts (re-verified 2026-12-16)

Script: `php backend/scripts/verify_railway_counts.php`

| Table | Count |
|-------|------:|
| users | 12 |
| students | 27 |
| announcements | 5 |
| events | 3 |
| event_rsvps | 4 |
| schedules | 7 |
| notifications | 10 |
| chatbot_messages | 0 |

| Role split | Count |
|------------|------:|
| student | 7 |
| faculty | 4 |
| admin | 1 |

| Integrity check | Result |
|-----------------|--------|
| Duplicate emails | 0 |
| Duplicate student_numbers | 0 |
| Orphan RSVPs | 0 |
| Orphan announcements | 0 |
| `verify_status` | **PASS** |

Password hashes, timestamps, and ownership were preserved on insert; existing Railway rows were not overwritten.

---

## 2. Account rules (enforced)

| Rule | Implementation | Evidence |
|------|----------------|----------|
| Public register → Student only | `AuthController::register` rejects `role` payload; `forceFill(['role'=>'student'])` | `RolePolicyApiTest` |
| Faculty create/approve by Admin | `POST /api/v1/admin/faculty` + `EnsureIsAdmin`; temporary password + `must_change_password` | `RolePolicyApiTest`, `AdminUserController` |
| Admin create | Artisan `campusconnect:create-admin` (`CreateAdminUser`) and/or authenticated admin ops | Console command present |
| No role escalation via profile/register | Profile rejects `role` changes | `AuthController::updateProfile` |
| Students CRUD staff-only | `EnsureIsFaculty` (admin OR faculty) on `students` resource | Routes + tests |
| Announcement writes admin-only | `EnsureIsAdmin` | Routes + Module12 / RolePolicy coverage |
| Event writes faculty/admin | `EnsureIsFaculty` | Routes + Module12 |
| Demo vs real | Flutter `DEMO_MODE` dart-define (default false); production builds force `DEMO_MODE=false` | `config.dart`, `vercel_build.sh` |

---

## 3. Feature / permission matrix

Legend: **API** = backend route; **UI** = Flutter screen wired; **Tested** = automated or live check this run.

### 3.1 Student

| Feature | API | UI | Tested | Notes |
|---------|-----|----|--------|-------|
| Register | Yes | Yes (`register_screen`) | PHPUnit + widget | Always student role |
| Login / logout | Yes | Yes | PHPUnit + widget | |
| Profile view/edit | Yes | Yes | Widget | Role not editable |
| Announcements list/detail | Yes | Yes | Module12 + UI load states | Read-only |
| Events list + RSVP | Yes | Yes | Module12 | |
| Schedules list | Yes (GET) | Yes | Module12 | Read-only; no write API |
| Notifications | Yes | Yes | Module12 | |
| Search (students module) | Staff API | Student blocked | RolePolicy | Students cannot access `/students` |
| Change password | Yes | Yes | RolePolicy | |
| Chatbot | Yes | **No mobile UI** | Module12 API only | Gap |

### 3.2 Faculty

| Feature | API | UI | Tested | Notes |
|---------|-----|----|--------|-------|
| Login | Yes | Yes | Live accounts migrated | |
| Temporary password change | Yes | Yes (`change_password_screen`) | RolePolicy | Splash/login redirect when flag set |
| Profile | Yes | Yes | Widget | |
| Announcements read | Yes | Yes | | |
| Announcements create/edit/delete | **Admin only** | **No create UI** | | Faculty cannot write announcements by design |
| Events create/edit/delete | Yes | **No create/edit UI** | API Module12 | **UI gap** |
| Events RSVP (as user) | Yes | Yes | | |
| Schedules | GET only | Yes | | No write API |
| Notifications | Yes | Yes | | |
| Students CRUD | Yes | Yes (list/form/detail + FAB) | StudentApiTest | Staff-gated FAB/actions |
| Faculty create | Admin only | N/A | | |

### 3.3 Admin

| Feature | API | UI | Tested | Notes |
|---------|-----|----|--------|-------|
| Login | Yes | Yes | | |
| Dashboard | N/A (home tabs) | Home navigation | Partial | No separate admin dashboard SPA |
| User list | `GET /admin/users` | **No dedicated list UI** | API present | Gap |
| Create faculty | `POST /admin/faculty` | Profile dialog | RolePolicy | Shows one-time temp password |
| Activate / update user | `PATCH /admin/users/{id}` | **No UI** | API present | Gap |
| Announcements CRUD | Yes | Read UI only | Module12 writes | **Create/edit UI gap** |
| Events CRUD | Yes (faculty middleware) | Read + RSVP UI | Module12 | **Create/edit UI gap** |
| Schedules | GET only | Yes | | No admin schedule writer |
| Notifications | Yes | Yes | | |
| Roles / permissions | Column `users.role` | Display only | | No separate permissions tables |
| Create admin | Artisan command | CLI | Code present | Not exercised live this run |

---

## 4. Code / product fixes in this batch

- Non-destructive full migrator + Railway count verifier scripts.
- `must_change_password` column + User cast; change-password API.
- Register/profile role escalation blocked.
- Admin faculty create + user list/update routes.
- Students API restricted to faculty/admin; Flutter staff-only FAB/edit/delete.
- Change-password screen + splash/login redirect.
- Admin create-faculty dialog on profile.
- PHPUnit isolation hardened (`migrate:fresh --force`, cleared production DB env bleed).

---

## 5. Validation evidence

### 5.1 Backend

```
php artisan test
→ Tests: 51 passed (356 assertions)

composer audit --format=plain
→ No security vulnerability advisories found.
```

### 5.2 Frontend

```
flutter analyze → No issues found
flutter test → All tests passed! (32)
flutter build web --release --dart-define=BASE_URL=https://campusconnect-api-wjga.onrender.com/api/v1 --dart-define=DEMO_MODE=false
→ √ Built build\web
flutter build apk --release (same dart-defines)
→ √ Built build\app\outputs\flutter-apk\app-release.apk (53.3MB)
```

### 5.3 Live API (pre-push baseline)

```
GET https://campusconnect-api-wjga.onrender.com/up → 200
GET /api/v1/health → success, commit fab0b47
GET /api/v1/health/ready → database=ok
```

Post-push Auto-Deploy must move `commit` beyond `fab0b47` for this batch’s routes/column-aware code. Railway already has `must_change_password` and merged data.

### 5.4 Synthetic / disposable tests

- PHPUnit uses isolated SQLite `:memory:` only (no production mutation).
- No long-lived synthetic production users were left from this validation pass.
- Phase 8 disposable users were cleaned in prior work; not re-created here.

---

## 6. Deployment status

| Surface | Status | Notes |
|---------|--------|-------|
| Railway MySQL | **Live data merged** | Counts verified |
| Render API | **Auto-Deploy on commit** (`render.yaml`) | Baseline `fab0b47` healthy before this push |
| Flutter Web / Vercel | Build artifacts OK locally; `vercel_build.sh` pins correct `BASE_URL` | Vercel production redeploy depends on git push / Vercel project wiring |
| Android APK | Built locally with production `BASE_URL` | Not uploaded to a store in this run |

---

## 7. Remaining blockers / gaps (honest)

1. **Flutter lacks create/edit UIs** for announcements and events (API ready for admin/faculty).
2. **No schedule write API** — schedules are read-only end-to-end.
3. **Chatbot** has API + tests but **no Flutter screen**.
4. **Admin user management UI** incomplete (create faculty only; no user list/activation screen).
5. **Full manual E2E** of every button/route/role against production was **not** executed; do not treat matrix “API Yes” rows as UI-certified.
6. **CORS / `SANCTUM_STATEFUL_DOMAINS`** for a specific Vercel origin must match the deployed frontend host (dashboard env; not verified against a live Vercel URL in this run).
7. Soft-skipped local student with colliding `student_number` was **not** imported (Railway row kept). Manual review if that local record is still required under a new number.

---

## 8. How to re-verify

```bash
# Railway integrity (uses backend/.env.railway; prints no passwords)
php backend/scripts/verify_railway_counts.php

# Isolated suite
cd backend && php artisan test && composer audit

# Client
cd frontend && flutter analyze && flutter test
flutter build web --release --dart-define=BASE_URL=https://campusconnect-api-wjga.onrender.com/api/v1 --dart-define=DEMO_MODE=false
```

After Render Auto-Deploy:

```bash
curl -sS https://campusconnect-api-wjga.onrender.com/api/v1/health
# expect commit short SHA of this push; then /health/ready → database=ok
```

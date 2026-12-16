# CampusConnect Frontend

Flutter client for the CampusConnect API (`backend/`).

## Run

```bash
flutter pub get
flutter run
```

Override API base URL:

```bash
flutter run --dart-define=BASE_URL=http://127.0.0.1:8000/api/v1
```

Local **synthetic** demo auto-fill on role chips (disabled by default). Pass
credentials only via dart-defines — never hardcode real university accounts:

```bash
# Create/refresh Railway accounts first:
#   php backend/scripts/ensure_synthetic_demo_accounts.php
flutter run --dart-define=DEMO_MODE=true \
  --dart-define=DEMO_STUDENT_EMAIL=demo.student@campusconnect.test \
  --dart-define=DEMO_STUDENT_PASSWORD=DemoStudent!2026 \
  --dart-define=DEMO_FACULTY_EMAIL=demo.faculty@campusconnect.test \
  --dart-define=DEMO_FACULTY_PASSWORD=DemoFaculty!2026 \
  --dart-define=DEMO_ADMIN_EMAIL=demo.admin@campusconnect.test \
  --dart-define=DEMO_ADMIN_PASSWORD=DemoAdmin!2026
```

Chips label as **Demo Student / Demo Faculty / Demo Admin** when `DEMO_MODE=true`. Tapping a chip fills credentials only — it does not submit login.

### Vercel Environment Variables

`tool/vercel_build.sh` passes these through `--dart-define` (defaults are synthetic `@campusconnect.test` accounts):

| Variable | Default |
|----------|---------|
| `DEMO_MODE` | `true` |
| `DEMO_STUDENT_EMAIL` / `DEMO_STUDENT_PASSWORD` | `demo.student@campusconnect.test` / `DemoStudent!2026` |
| `DEMO_FACULTY_EMAIL` / `DEMO_FACULTY_PASSWORD` | `demo.faculty@campusconnect.test` / `DemoFaculty!2026` |
| `DEMO_ADMIN_EMAIL` / `DEMO_ADMIN_PASSWORD` | `demo.admin@campusconnect.test` / `DemoAdmin!2026` |
| `BASE_URL` | Render API `/api/v1` |

Build fails if `DEMO_MODE=true` and any demo email is not `@campusconnect.test`. Demo Admin mutations are limited to synthetic accounts/data on the API.

## Android flavors (Demo / Production)

| Flavor | applicationId | DEMO_MODE | Build |
|--------|---------------|-----------|-------|
| `demo` | `com.campusconnect.app.demo` | `true` (synthetic `@campusconnect.test`) | `tool/build_android_demo.ps1` |
| `production` | `com.campusconnect.app` | `false` | `tool/build_android_production.ps1` |

Both target `https://campusconnect-api-wjga.onrender.com/api/v1`. Release signing requires a local `android/key.properties` + `upload-keystore.jks` (gitignored). See `docs/ANDROID_RELEASE_REPORT.md`.

## Flutter SDK pin

Pinned in `.flutter-version` (currently **3.47.8**). Vercel install/build scripts clone that tag.

## Web build (Vercel)

```bash
flutter build web --release --dart-define=BASE_URL=https://campusconnect-api-wjga.onrender.com/api/v1
```

Output: `build/web/`

### Vercel project settings

| Setting | Value |
|---------|--------|
| **Root Directory** | `frontend` |
| **Framework Preset** | Other |
| **Install Command** | `bash tool/vercel_install.sh` |
| **Build Command** | `bash tool/vercel_build.sh` |
| **Output Directory** | `build/web` |

Environment variables (Production / Preview / Development):

| Name | Value |
|------|--------|
| `BASE_URL` | `https://campusconnect-api-wjga.onrender.com/api/v1` |

`vercel.json` wires install/build/output and SPA fallback to `index.html`. The build script passes `BASE_URL` through `--dart-define=BASE_URL=…` (required for `String.fromEnvironment`).

**After first Vercel URL is known:** set Render `CORS_ALLOWED_ORIGINS` (and Sanctum domains if cookie auth is used) to that origin. Token Bearer auth does not need stateful Sanctum domains.

## Package name

Pub package name is `campusconnect_mobile` (historical). Use `package:campusconnect_mobile/...` imports.

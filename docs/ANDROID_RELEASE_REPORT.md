# CampusConnect — Android Demo & Production Release Report

**Date:** 2026-12-16  
**Repo HEAD (config push):** see git after commit  
**API:** `https://campusconnect-api-wjga.onrender.com/api/v1` (Render → Railway MySQL)

Status legend: **PASS** | **FAIL** | **BLOCKED**

---

## 1. Pre-change inspection

| Item | Before | After / notes |
|------|--------|----------------|
| Application ID | `com.example.campusconnect_mobile` | Production `com.campusconnect.app`; Demo `com.campusconnect.app.demo` |
| App name (label) | `campusconnect_mobile` | Production **CampusConnect**; Demo **CampusConnect Demo** |
| Version name / code | `1.0.0` / `1` (`pubspec`) | `1.0.1` / `2` |
| Icons | Default Flutter `@mipmap/ic_launcher` (mdpi–xxxhdpi) | Unchanged (default launcher icons present) |
| Splash | White `launch_background` + `LaunchTheme` | Unchanged |
| Internet permission | Only in `debug`/`profile` manifests | Added to **main** `AndroidManifest.xml` |
| minSdk | Flutter default **24** | Unchanged (`flutter.minSdkVersion`) |
| targetSdk / compileSdk | Flutter default **36** | Unchanged |
| Release signing | Debug keystore (TODO in Gradle) | Wired to gitignored `key.properties` + `upload-keystore.jks` (**keystore not created yet**) |

---

## 2. Flavors

| Flavor | applicationId | App name | DEMO_MODE | Credentials |
|--------|---------------|----------|-----------|-------------|
| `demo` | `com.campusconnect.app.demo` | CampusConnect Demo | `true` | Synthetic `@campusconnect.test` via `--dart-define` only |
| `production` | `com.campusconnect.app` | CampusConnect | `false` | None embedded |

Both flavors use the live Render API base URL (Railway-backed).

Build helpers (require keystore):

- `frontend/tool/build_android_demo.ps1`
- `frontend/tool/build_android_production.ps1`
- Shared defines: `frontend/tool/android_release_defines.ps1`

Template: `frontend/android/key.properties.example` (safe to commit).

---

## 3. Signing (BLOCKED until keystore exists)

**No** `*.jks` / `key.properties` is present in the workspace (correctly gitignored).

### Create the upload keystore (run locally — you choose passwords)

From `frontend/`:

```bat
keytool -genkey -v -keystore android\upload-keystore.jks -storetype JKS -keyalg RSA -keysize 2048 -validity 10000 -alias campusconnect
```

Then create `frontend/android/key.properties` (never commit):

```properties
storePassword=<YOUR_STORE_PASSWORD>
keyPassword=<YOUR_KEY_PASSWORD>
keyAlias=campusconnect
storeFile=upload-keystore.jks
```

After that, re-run the build scripts to produce signed Demo APK, Production APK, and Production AAB.

Release builds **do not** fall back to the debug keystore.

---

## 4. Automated tests (this session)

| Check | Status | Evidence |
|-------|--------|----------|
| `flutter analyze` | **PASS** | No issues found |
| `flutter test` (default) | **PASS** | 36 passed, 1 skipped |
| Demo autofill widget test (`DEMO_MODE=true`) | **PASS** | Demo chips + synthetic emails |
| Live API demo logins + lists + `/health/ready` | **PASS** | student/faculty/admin; `database=ok`; announcements/events/schedules readable |
| Full on-device UI matrix (registration, CRUD, RSVP, chatbot, offline, etc.) | **BLOCKED** | Emulator launched Demo debug APK only; full role UI matrix not completed this session |
| Signed Demo APK / Prod APK / Prod AAB | **BLOCKED** | Awaiting local keystore + `key.properties` |

---

## 5. Build artifacts (this session)

| Artifact | Status | Path / notes |
|----------|--------|--------------|
| Demo **debug** APK (flavor validation) | **PASS** | `frontend/build/app/outputs/flutter-apk/app-demo-debug.apk` (~158.9 MB / 166,638,803 bytes; debug-signed; validates flavors) |
| Signed Demo release APK | **BLOCKED** | Needs keystore |
| Signed Production release APK | **BLOCKED** | Needs keystore |
| Signed Production AAB | **BLOCKED** | Needs keystore |
| SHA-256 checksums (release) | **BLOCKED** | Generate after signed builds |

Debug APK size (this machine): see filesystem after build (~tens of MB).

---

## 6. Device / emulator smoke

| Check | Status | Notes |
|-------|--------|-------|
| Emulator available | **PASS** | `Medium_Phone_API_36.0`, `Pixel_7` listed |
| Install Demo **debug** APK on emulator | **PASS** | `adb install` Success → `package:com.campusconnect.app.demo`; activity started |
| Install + smoke **signed** release APK | **BLOCKED** | Pending keystore + signed build |
| Railway data sync via API | **PASS** | Render `/api/v1/health/ready` → `database=ok` with demo sessions |

Google Play publish: **not performed** (explicitly withheld).

---

## 7. Remaining blockers

1. **Create upload keystore** with the `keytool` command above (interactive passwords — do not paste them into chat/git).
2. **Add** `frontend/android/key.properties` pointing at `upload-keystore.jks`.
3. **Rebuild** signed Demo APK + Production APK + Production AAB; record SHA-256 in this report.
4. **Install** on emulator/device and complete the UI smoke checklist.
5. Play Store upload only after your explicit approval.

---

## 8. Safe commit scope

Committed: Gradle flavors, package rename, INTERNET permission, app labels, build scripts, `key.properties.example`, this report, version bump.

**Not** committed: `key.properties`, `*.jks`, `*.keystore`, passwords, or real university credentials.

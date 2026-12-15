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

## Web build (future Vercel)

```bash
flutter build web --release --dart-define=BASE_URL=https://YOUR_RENDER_API/api/v1
```

Output: `build/web/`

## Package name

Pub package name is `campusconnect_mobile` (historical). Use `package:campusconnect_mobile/...` imports.

#!/usr/bin/env bash
# Production Flutter web build for Vercel. Injects BASE_URL via --dart-define.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

VERSION="$(tr -d '[:space:]' < .flutter-version)"
FLUTTER_DIR="${FLUTTER_HOME:-${HOME}/flutter-sdk-${VERSION}}"
export PATH="${FLUTTER_DIR}/bin:${PATH}"

# Production API (override with Vercel env BASE_URL if needed).
BASE_URL="${BASE_URL:-https://campusconnect-api-wjga.onrender.com/api/v1}"

echo "vercel_build: Flutter $(flutter --version | head -n 1)"
echo "vercel_build: BASE_URL=${BASE_URL}"

# DEMO_MODE must stay false in production so role chips never auto-fill credentials.
flutter build web --release \
  --dart-define=BASE_URL="${BASE_URL}" \
  --dart-define=DEMO_MODE=false

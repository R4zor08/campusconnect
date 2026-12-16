#!/usr/bin/env bash
# Production Flutter web build for Vercel. Injects BASE_URL + DEMO_MODE via --dart-define.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

VERSION="$(tr -d '[:space:]' < .flutter-version)"
FLUTTER_DIR="${FLUTTER_HOME:-${HOME}/flutter-sdk-${VERSION}}"
export PATH="${FLUTTER_DIR}/bin:${PATH}"

# Production API (override with Vercel env BASE_URL if needed).
BASE_URL="${BASE_URL:-https://campusconnect-api-wjga.onrender.com/api/v1}"

# Hosted demo site: enable DEMO_MODE unless explicitly disabled in Vercel env.
# Credentials come from Vercel Environment Variables with synthetic defaults only
# (@campusconnect.test) — never real university accounts.
DEMO_MODE="${DEMO_MODE:-true}"
DEMO_STUDENT_EMAIL="${DEMO_STUDENT_EMAIL:-demo.student@campusconnect.test}"
DEMO_STUDENT_PASSWORD="${DEMO_STUDENT_PASSWORD:-DemoStudent!2026}"
DEMO_FACULTY_EMAIL="${DEMO_FACULTY_EMAIL:-demo.faculty@campusconnect.test}"
DEMO_FACULTY_PASSWORD="${DEMO_FACULTY_PASSWORD:-DemoFaculty!2026}"
DEMO_ADMIN_EMAIL="${DEMO_ADMIN_EMAIL:-demo.admin@campusconnect.test}"
DEMO_ADMIN_PASSWORD="${DEMO_ADMIN_PASSWORD:-DemoAdmin!2026}"

require_synthetic() {
  local label="$1"
  local email="$2"
  case "${email}" in
    *@campusconnect.test) ;;
    *)
      echo "vercel_build: ERROR ${label} must be a synthetic @campusconnect.test address (got: ${email})" >&2
      exit 1
      ;;
  esac
}

if [[ "${DEMO_MODE}" == "true" || "${DEMO_MODE}" == "1" ]]; then
  require_synthetic DEMO_STUDENT_EMAIL "${DEMO_STUDENT_EMAIL}"
  require_synthetic DEMO_FACULTY_EMAIL "${DEMO_FACULTY_EMAIL}"
  require_synthetic DEMO_ADMIN_EMAIL "${DEMO_ADMIN_EMAIL}"
fi

echo "vercel_build: Flutter $(flutter --version | head -n 1)"
echo "vercel_build: BASE_URL=${BASE_URL}"
echo "vercel_build: DEMO_MODE=${DEMO_MODE}"
echo "vercel_build: demo emails=${DEMO_STUDENT_EMAIL}, ${DEMO_FACULTY_EMAIL}, ${DEMO_ADMIN_EMAIL}"

flutter build web --release \
  --dart-define=BASE_URL="${BASE_URL}" \
  --dart-define=DEMO_MODE="${DEMO_MODE}" \
  --dart-define=DEMO_STUDENT_EMAIL="${DEMO_STUDENT_EMAIL}" \
  --dart-define=DEMO_STUDENT_PASSWORD="${DEMO_STUDENT_PASSWORD}" \
  --dart-define=DEMO_FACULTY_EMAIL="${DEMO_FACULTY_EMAIL}" \
  --dart-define=DEMO_FACULTY_PASSWORD="${DEMO_FACULTY_PASSWORD}" \
  --dart-define=DEMO_ADMIN_EMAIL="${DEMO_ADMIN_EMAIL}" \
  --dart-define=DEMO_ADMIN_PASSWORD="${DEMO_ADMIN_PASSWORD}"

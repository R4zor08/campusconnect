#!/usr/bin/env bash
# Install pinned Flutter SDK for Vercel (see ../.flutter-version).
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

VERSION="$(tr -d '[:space:]' < .flutter-version)"
FLUTTER_DIR="${FLUTTER_HOME:-${HOME}/flutter-sdk-${VERSION}}"

if [[ ! -x "${FLUTTER_DIR}/bin/flutter" ]]; then
  echo "vercel_install: cloning Flutter ${VERSION} -> ${FLUTTER_DIR}"
  rm -rf "${FLUTTER_DIR}"
  git clone https://github.com/flutter/flutter.git \
    --depth 1 \
    --branch "${VERSION}" \
    "${FLUTTER_DIR}"
else
  echo "vercel_install: reusing Flutter at ${FLUTTER_DIR}"
fi

export PATH="${FLUTTER_DIR}/bin:${PATH}"
flutter --version
flutter config --no-analytics --enable-web
flutter precache --web
flutter pub get

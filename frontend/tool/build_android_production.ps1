# Build signed Production release APK + AAB (requires android/key.properties + keystore).
$ErrorActionPreference = "Stop"
$frontend = Split-Path $PSScriptRoot -Parent
Set-Location $frontend
. "$PSScriptRoot\android_release_defines.ps1"

if (-not (Test-Path "android\key.properties")) {
  Write-Error "Missing android/key.properties. Create the keystore first (see docs/ANDROID_RELEASE_REPORT.md)."
}

flutter build apk --release --flavor production $CcProductionDefines
flutter build appbundle --release --flavor production $CcProductionDefines
Write-Host "APK: build\app\outputs\flutter-apk\app-production-release.apk"
Write-Host "AAB: build\app\outputs\bundle\productionRelease\app-production-release.aab"

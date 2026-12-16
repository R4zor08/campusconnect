# Build signed Demo release APK (requires android/key.properties + keystore).
$ErrorActionPreference = "Stop"
$root = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
# $PSScriptRoot = frontend/tool → frontend
$frontend = Split-Path $PSScriptRoot -Parent
Set-Location $frontend
. "$PSScriptRoot\android_release_defines.ps1"

if (-not (Test-Path "android\key.properties")) {
  Write-Error "Missing android/key.properties. Create the keystore first (see docs/ANDROID_RELEASE_REPORT.md)."
}

flutter build apk --release --flavor demo $CcDemoDefines
Write-Host "Artifact: build\app\outputs\flutter-apk\app-demo-release.apk"

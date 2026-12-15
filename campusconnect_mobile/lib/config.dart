import 'package:flutter/foundation.dart';

// lib/config.dart — environment-based and platform-aware configuration
class AppConfig {
  static const String _envUrl = String.fromEnvironment("BASE_URL");

  static String get baseUrl {
    if (_envUrl.isNotEmpty) return _envUrl;
    // Android emulator requires 10.0.2.2 to access host machine
    if (!kIsWeb && defaultTargetPlatform == TargetPlatform.android) {
      return "http://10.0.2.2:8000/api/v1";
    }
    // Windows desktop, web browser, macOS, Linux use localhost
    return "http://127.0.0.1:8000/api/v1";
  }
}


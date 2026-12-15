import 'package:flutter/foundation.dart';

// lib/config.dart — environment-based and platform-aware configuration
class AppConfig {
  static const String _envUrl = String.fromEnvironment("BASE_URL");

  /// Local-dev helper only. Disabled by default; enable with
  /// `--dart-define=DEMO_MODE=true` (never set on Vercel/production builds).
  static const bool demoMode = bool.fromEnvironment(
    "DEMO_MODE",
    defaultValue: false,
  );

  // Optional demo credentials (empty unless passed via --dart-define).
  static const String demoStudentEmail =
      String.fromEnvironment("DEMO_STUDENT_EMAIL");
  static const String demoStudentPassword =
      String.fromEnvironment("DEMO_STUDENT_PASSWORD");
  static const String demoFacultyEmail =
      String.fromEnvironment("DEMO_FACULTY_EMAIL");
  static const String demoFacultyPassword =
      String.fromEnvironment("DEMO_FACULTY_PASSWORD");
  static const String demoAdminEmail =
      String.fromEnvironment("DEMO_ADMIN_EMAIL");
  static const String demoAdminPassword =
      String.fromEnvironment("DEMO_ADMIN_PASSWORD");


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


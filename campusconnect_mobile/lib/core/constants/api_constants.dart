import '../../config.dart';

class ApiConstants {
  ApiConstants._();

  // Shares the platform-aware base URL from config.dart (…/api/v1).
  static String get baseUrl => AppConfig.baseUrl;

  // Student endpoints
  static const String students = '/students';
  static String student(int id) => '/students/$id';

  // Auth endpoints (from Module 14)
  static const String login = '/auth/login';
  static const String logout = '/auth/logout';
  static const String me = '/auth/me';

  // Pagination
  static const int defaultPerPage = 10;
}

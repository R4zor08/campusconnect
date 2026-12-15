import "package:dio/dio.dart";
import "package:shared_preferences/shared_preferences.dart";
import "../config.dart";
import "../models/announcement.dart";
import "../models/event.dart";
import "../models/schedule.dart";
import "../app/navigation.dart";

class _AuthInterceptor extends Interceptor {
  // ── onRequest: runs BEFORE every request ──────────────────────────
  @override
  void onRequest(
    RequestOptions options,
    RequestInterceptorHandler handler,
  ) async {
    final prefs = await SharedPreferences.getInstance();
    final token = prefs.getString("auth_token");
    // Only add header if token exists (public endpoints work without it)
    if (token != null) {
      options.headers["Authorization"] = "Bearer $token";
    }
    handler.next(options); // proceed with the (modified) request
  }

  // ── onError: runs when server returns non-2xx ─────────────────────
  @override
  void onError(
    DioException err,
    ErrorInterceptorHandler handler,
  ) async {
    if (err.response?.statusCode == 401) {
      // Token expired or revoked — clear it and redirect to login
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove("auth_token");
      await prefs.remove("user_data");
      // Navigate to login and clear the entire navigation stack
      redirectToLogin();
    }
    handler.next(err); // pass error to the calling widget's catch block
  }
}

class ApiService {
  static final ApiService _instance = ApiService._internal();
  factory ApiService() => _instance; // Singleton
  ApiService._internal() {
    _init();
  }

  late final Dio _dio;
  Dio get dio => _dio;

  void _init() {
    _dio = Dio(BaseOptions(
      baseUrl: AppConfig.baseUrl,
      connectTimeout: const Duration(seconds: 10),
      receiveTimeout: const Duration(seconds: 10),
      headers: {
        "Accept": "application/json",
        "Content-Type": "application/json",
      },
    ));
    _dio.interceptors.add(_AuthInterceptor());
  }

  // ── ANNOUNCEMENTS ─────────────────────────────────────────────────
  Future<List<Announcement>> getAnnouncements({
    String? category,
    bool? pinned,
  }) async {
    final params = <String, dynamic>{};
    if (category != null && category.isNotEmpty) {
      params["category"] = category;
    }
    if (pinned == true) {
      params["pinned"] = "true";
    }
    final response = await _dio.get("/announcements", queryParameters: params);
    return (response.data["data"] as List)
        .map((j) => Announcement.fromJson(j as Map<String, dynamic>))
        .toList();
  }

  // ── EVENTS ────────────────────────────────────────────────────────
  Future<List<Event>> getEvents({String? category, String? status}) async {
    final params = <String, dynamic>{};
    if (category != null && category.isNotEmpty) {
      params["category"] = category;
    }
    if (status != null && status.isNotEmpty) {
      params["status"] = status;
    }
    final response = await _dio.get("/events", queryParameters: params);
    return (response.data["data"] as List)
        .map((j) => Event.fromJson(j as Map<String, dynamic>))
        .toList();
  }

  Future<Map<String, dynamic>> rsvpToEvent(int eventId) async {
    final response = await _dio.post("/events/$eventId/rsvp");
    return response.data["data"] as Map<String, dynamic>;
  }

  // ── SCHEDULE ──────────────────────────────────────────────────────
  Future<ScheduleData> getSchedule() async {
    final response = await _dio.get("/schedules");
    return ScheduleData.fromJson(response.data["data"] as Map<String, dynamic>);
  }

  // ── NOTIFICATIONS ─────────────────────────────────────────────────
  Future<Map<String, dynamic>> getNotifications({
    bool unreadOnly = false,
    String? type,
  }) async {
    final params = <String, dynamic>{};
    if (unreadOnly) {
      params["unread"] = "true";
    }
    if (type != null && type.isNotEmpty) {
      params["type"] = type;
    }
    final response = await _dio.get("/notifications", queryParameters: params);
    return response.data["data"] as Map<String, dynamic>;
    // Returns: { "unread_count": N, "notifications": [...] }
  }

  Future<void> markNotificationRead(int notificationId) async {
    await _dio.patch("/notifications/$notificationId/read");
  }

  Future<void> deleteNotification(int notificationId) async {
    await _dio.delete("/notifications/$notificationId");
  }
}

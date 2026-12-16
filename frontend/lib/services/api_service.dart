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

  Future<Announcement> createAnnouncement(Map<String, dynamic> data) async {
    final response = await _dio.post("/announcements", data: data);
    return Announcement.fromJson(response.data["data"] as Map<String, dynamic>);
  }

  Future<Announcement> updateAnnouncement(
    int id,
    Map<String, dynamic> data,
  ) async {
    final response = await _dio.put("/announcements/$id", data: data);
    return Announcement.fromJson(response.data["data"] as Map<String, dynamic>);
  }

  Future<void> deleteAnnouncement(int id) async {
    await _dio.delete("/announcements/$id");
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

  Future<void> cancelRsvp(int eventId) async {
    await _dio.delete("/events/$eventId/rsvp");
  }

  Future<Event> createEvent(Map<String, dynamic> data) async {
    final response = await _dio.post("/events", data: data);
    return Event.fromJson(response.data["data"] as Map<String, dynamic>);
  }

  Future<Event> updateEvent(int id, Map<String, dynamic> data) async {
    final response = await _dio.put("/events/$id", data: data);
    return Event.fromJson(response.data["data"] as Map<String, dynamic>);
  }

  Future<void> deleteEvent(int id) async {
    await _dio.delete("/events/$id");
  }

  // ── SCHEDULE ──────────────────────────────────────────────────────
  Future<ScheduleData> getSchedule() async {
    final response = await _dio.get("/schedules");
    return ScheduleData.fromJson(response.data["data"] as Map<String, dynamic>);
  }

  Future<ScheduleData> getManageSchedule(int userId) async {
    final response = await _dio.get(
      "/schedules/manage",
      queryParameters: {"user_id": userId},
    );
    return ScheduleData.fromJson(response.data["data"] as Map<String, dynamic>);
  }

  Future<ScheduleEntry> createScheduleEntry(Map<String, dynamic> data) async {
    final response = await _dio.post("/schedules", data: data);
    return ScheduleEntry.fromJson(response.data["data"] as Map<String, dynamic>);
  }

  Future<ScheduleEntry> updateScheduleEntry(
    int id,
    Map<String, dynamic> data,
  ) async {
    final response = await _dio.put("/schedules/$id", data: data);
    return ScheduleEntry.fromJson(response.data["data"] as Map<String, dynamic>);
  }

  Future<void> deleteScheduleEntry(int id) async {
    await _dio.delete("/schedules/$id");
  }

  // ── CHATBOT ───────────────────────────────────────────────────────
  Future<Map<String, dynamic>> sendChatbotMessage({
    required String message,
    String? conversationId,
  }) async {
    final response = await _dio.post(
      "/chatbot",
      data: {
        "message": message,
        if (conversationId != null && conversationId.isNotEmpty)
          "conversation_id": conversationId,
      },
    );
    return response.data["data"] as Map<String, dynamic>;
  }

  Future<List<Map<String, dynamic>>> getChatbotHistory() async {
    final response = await _dio.get("/chatbot/history");
    final list = response.data["data"] as List;
    return list.map((e) => Map<String, dynamic>.from(e as Map)).toList();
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

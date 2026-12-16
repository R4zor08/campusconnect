import 'dart:convert';
import 'package:dio/dio.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../config.dart';
import '../app/navigation.dart';

class _AuthInterceptor extends Interceptor {
  @override
  void onRequest(
    RequestOptions options,
    RequestInterceptorHandler handler,
  ) async {
    final prefs = await SharedPreferences.getInstance();
    final token = prefs.getString('auth_token');
    // Only add header if token exists (public endpoints work without it)
    if (token != null) {
      options.headers['Authorization'] = 'Bearer $token';
    }
    handler.next(options);
  }

  @override
  void onError(
    DioException err,
    ErrorInterceptorHandler handler,
  ) async {
    if (err.response?.statusCode == 401) {
      // Token expired or revoked — clear it and redirect to login
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove('auth_token');
      await prefs.remove('user_data');
      redirectToLogin();
    }
    handler.next(err);
  }
}

class AuthService {
  static final AuthService _instance = AuthService._internal();
  factory AuthService() => _instance;
  AuthService._internal() {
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
        'Accept': 'application/json',
        'Content-Type': 'application/json',
      },
    ));
    _dio.interceptors.add(_AuthInterceptor());
  }

  // ── LOGIN ────────────────────────────────────────────────────────
  Future<Map<String, dynamic>> login(String email, String password) async {
    final response = await _dio.post(
      '/auth/login',
      data: {'email': email, 'password': password},
    );
    final data = response.data['data'] as Map<String, dynamic>;
    await _saveAuthData(data);
    return data['user'] as Map<String, dynamic>;
  }

  // ── REGISTER ─────────────────────────────────────────────────────
  Future<Map<String, dynamic>> register({
    required String name,
    required String email,
    required String password,
    String? studentId,
  }) async {
    final response = await _dio.post(
      '/auth/register',
      data: {
        'name': name,
        'email': email,
        'password': password,
        'password_confirmation': password,
        if (studentId != null && studentId.isNotEmpty) 'student_id': studentId,
      },
    );
    final data = response.data['data'] as Map<String, dynamic>;
    await _saveAuthData(data);
    return data['user'] as Map<String, dynamic>;
  }

  // ── GET CURRENT USER ─────────────────────────────────────────────
  Future<Map<String, dynamic>> getMe() async {
    final response = await _dio.get('/auth/me');
    final user = response.data['data'] as Map<String, dynamic>;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('user_data', jsonEncode(user));
    return user;
  }

  // ── LOGOUT ───────────────────────────────────────────────────────
  Future<void> logout() async {
    try {
      await _dio.post('/auth/logout');
    } catch (_) {} // ignore API errors — always clear local state
    await clearAuthData();
  }

  // ── UPDATE PROFILE ───────────────────────────────────────────────
  Future<Map<String, dynamic>> updateProfile({
    String? name,
    String? studentId,
  }) async {
    final response = await _dio.put(
      '/auth/profile',
      data: {
        if (name != null) 'name': name,
        if (studentId != null) 'student_id': studentId,
      },
    );
    final user = response.data['data'] as Map<String, dynamic>;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('user_data', jsonEncode(user));
    return user;
  }

  // ── CACHED USER ──────────────────────────────────────────────────
  Future<Map<String, dynamic>?> getCachedUser() async {
    final prefs = await SharedPreferences.getInstance();
    final json = prefs.getString('user_data');
    return json != null ? jsonDecode(json) as Map<String, dynamic> : null;
  }

  Future<String?> getCachedRole() async {
    final user = await getCachedUser();
    return user?['role'] as String?;
  }

  Future<bool> isStaff() async {
    final role = await getCachedRole();
    return role == 'admin' || role == 'faculty';
  }

  Future<bool> isAdmin() async {
    return (await getCachedRole()) == 'admin';
  }

  Future<bool> mustChangePassword() async {
    final user = await getCachedUser();
    return user?['must_change_password'] == true;
  }

  Future<Map<String, dynamic>> changePassword({
    required String currentPassword,
    required String password,
  }) async {
    final response = await _dio.post(
      '/auth/change-password',
      data: {
        'current_password': currentPassword,
        'password': password,
        'password_confirmation': password,
      },
    );
    final data = response.data['data'] as Map<String, dynamic>;
    final user = data['user'] as Map<String, dynamic>;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('user_data', jsonEncode(user));
    return user;
  }

  Future<List<Map<String, dynamic>>> listUsers({
    String? role,
    String? search,
    bool? isActive,
  }) async {
    final params = <String, dynamic>{};
    if (role != null && role.isNotEmpty) {
      params['role'] = role;
    }
    if (search != null && search.isNotEmpty) {
      params['search'] = search;
    }
    if (isActive != null) {
      params['is_active'] = isActive ? 'true' : 'false';
    }
    final response = await _dio.get('/admin/users', queryParameters: params);
    final data = response.data['data'] as Map<String, dynamic>;
    final users = data['users'] as List;
    return users.map((u) => Map<String, dynamic>.from(u as Map)).toList();
  }

  Future<Map<String, dynamic>> updateUser(
    int id, {
    String? name,
    String? role,
    bool? mustChangePassword,
    bool? isActive,
  }) async {
    final response = await _dio.patch(
      '/admin/users/$id',
      data: {
        if (name != null) 'name': name,
        if (role != null) 'role': role,
        if (mustChangePassword != null)
          'must_change_password': mustChangePassword,
        if (isActive != null) 'is_active': isActive,
      },
    );
    final data = response.data['data'] as Map<String, dynamic>;
    return Map<String, dynamic>.from(data['user'] as Map);
  }

  Future<int?> getCachedUserId() async {
    final user = await getCachedUser();
    final id = user?['id'];
    if (id is int) return id;
    if (id is String) return int.tryParse(id);
    return null;
  }

  Future<Map<String, dynamic>> createFaculty({
    required String name,
    required String email,
    String? temporaryPassword,
  }) async {
    final response = await _dio.post(
      '/admin/faculty',
      data: {
        'name': name,
        'email': email,
        if (temporaryPassword != null && temporaryPassword.isNotEmpty)
          'temporary_password': temporaryPassword,
      },
    );
    return response.data['data'] as Map<String, dynamic>;
  }

  // ── HELPERS ──────────────────────────────────────────────────────
  Future<void> _saveAuthData(Map<String, dynamic> data) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('auth_token', data['token'] as String);
    await prefs.setString('user_data', jsonEncode(data['user']));
  }

  Future<void> clearAuthData() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('auth_token');
    await prefs.remove('user_data');
  }

  Future<String?> getToken() async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getString('auth_token');
  }

  Future<bool> isLoggedIn() async {
    final token = await getToken();
    return token != null && token.isNotEmpty;
  }
}

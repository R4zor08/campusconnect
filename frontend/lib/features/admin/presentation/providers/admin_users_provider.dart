import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../../services/auth_service.dart';

final adminUserSearchProvider = StateProvider<String>((ref) => '');

final adminUserRoleFilterProvider = StateProvider<String?>((ref) => null);

/// null = all, true = active only, false = inactive only
final adminUserActiveFilterProvider = StateProvider<bool?>((ref) => null);

class AdminUsersState {
  final List<Map<String, dynamic>> users;
  final bool isLoading;
  final String? error;

  const AdminUsersState({
    this.users = const [],
    this.isLoading = false,
    this.error,
  });

  AdminUsersState copyWith({
    List<Map<String, dynamic>>? users,
    bool? isLoading,
    String? error,
  }) =>
      AdminUsersState(
        users: users ?? this.users,
        isLoading: isLoading ?? this.isLoading,
        error: error,
      );
}

class AdminUsersNotifier extends AutoDisposeNotifier<AdminUsersState> {
  int _requestId = 0;

  @override
  AdminUsersState build() {
    ref.listen(adminUserSearchProvider, (_, __) => fetchUsers());
    ref.listen(adminUserRoleFilterProvider, (_, __) => fetchUsers());
    ref.listen(adminUserActiveFilterProvider, (_, __) => fetchUsers());
    Future.microtask(fetchUsers);
    return const AdminUsersState(isLoading: true);
  }

  String _dioMessage(DioException e) {
    if (e.type == DioExceptionType.connectionError) {
      return 'No internet connection. Check your WiFi.';
    }
    return e.response?.data?['message']?.toString() ??
        e.message ??
        'Request failed.';
  }

  Future<void> fetchUsers() async {
    final requestId = ++_requestId;
    state = state.copyWith(isLoading: true, error: null);
    try {
      final users = await AuthService().listUsers(
        role: ref.read(adminUserRoleFilterProvider),
        search: ref.read(adminUserSearchProvider),
        isActive: ref.read(adminUserActiveFilterProvider),
      );
      if (requestId != _requestId) return;
      state = state.copyWith(users: users, isLoading: false);
    } on DioException catch (e) {
      if (requestId != _requestId) return;
      state = state.copyWith(isLoading: false, error: _dioMessage(e));
    } catch (e) {
      if (requestId != _requestId) return;
      state = state.copyWith(isLoading: false, error: e.toString());
    }
  }

  Future<Map<String, dynamic>> updateUser(
    int id, {
    String? name,
    String? role,
    bool? mustChangePassword,
    bool? isActive,
  }) async {
    final updated = await AuthService().updateUser(
      id,
      name: name,
      role: role,
      mustChangePassword: mustChangePassword,
      isActive: isActive,
    );
    state = state.copyWith(
      users: state.users
          .map((u) => u['id'] == id ? updated : u)
          .toList(),
    );
    return updated;
  }

  Future<Map<String, dynamic>> createFaculty({
    required String name,
    required String email,
    String? temporaryPassword,
  }) async {
    final data = await AuthService().createFaculty(
      name: name,
      email: email,
      temporaryPassword: temporaryPassword,
    );
    await fetchUsers();
    return data;
  }
}

final adminUsersProvider =
    AutoDisposeNotifierProvider<AdminUsersNotifier, AdminUsersState>(
  AdminUsersNotifier.new,
);
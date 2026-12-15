import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../data/repositories/student_repository_impl.dart';
import '../../domain/entities/student.dart';
import '../../domain/repositories/student_repository.dart';
import '../../domain/usecases/create_student_usecase.dart';
import '../../domain/usecases/delete_student_usecase.dart';
import '../../domain/usecases/get_students_usecase.dart';
import '../../domain/usecases/update_student_usecase.dart';

// ── Repository provider ──────────────────────────────────────
final studentRepositoryProvider = Provider<StudentRepository>((ref) {
  return StudentRepositoryImpl();
});

// ── Use-case providers ───────────────────────────────────────
final getStudentsUseCaseProvider =
    Provider((ref) => GetStudentsUseCase(ref.watch(studentRepositoryProvider)));
final createStudentUseCaseProvider =
    Provider((ref) => CreateStudentUseCase(ref.watch(studentRepositoryProvider)));
final updateStudentUseCaseProvider =
    Provider((ref) => UpdateStudentUseCase(ref.watch(studentRepositoryProvider)));
final deleteStudentUseCaseProvider =
    Provider((ref) => DeleteStudentUseCase(ref.watch(studentRepositoryProvider)));

// ── Search query provider ────────────────────────────────────
final studentSearchProvider = StateProvider<String>((ref) => '');

// ── Student list state ───────────────────────────────────────
class StudentListState {
  final List<Student> students;
  final bool isLoading;
  final bool isLoadingMore;
  final String? error;
  final int currentPage;
  final int lastPage;
  final int total;

  const StudentListState({
    this.students = const [],
    this.isLoading = false,
    this.isLoadingMore = false,
    this.error,
    this.currentPage = 1,
    this.lastPage = 1,
    this.total = 0,
  });

  bool get hasMore => currentPage < lastPage;

  StudentListState copyWith({
    List<Student>? students,
    bool? isLoading,
    bool? isLoadingMore,
    String? error,
    int? currentPage,
    int? lastPage,
    int? total,
  }) =>
      StudentListState(
        students: students ?? this.students,
        isLoading: isLoading ?? this.isLoading,
        isLoadingMore: isLoadingMore ?? this.isLoadingMore,
        error: error,
        currentPage: currentPage ?? this.currentPage,
        lastPage: lastPage ?? this.lastPage,
        total: total ?? this.total,
      );
}

class StudentListNotifier extends AutoDisposeNotifier<StudentListState> {
  // Incremented per fetch so responses from older searches are ignored.
  int _requestId = 0;

  @override
  StudentListState build() {
    // Auto-fetch when the notifier is first read
    Future.microtask(() => fetchStudents());
    return const StudentListState(isLoading: true);
  }

  GetStudentsUseCase get _getStudents => ref.read(getStudentsUseCaseProvider);
  CreateStudentUseCase get _createStudent => ref.read(createStudentUseCaseProvider);
  UpdateStudentUseCase get _updateStudent => ref.read(updateStudentUseCaseProvider);
  DeleteStudentUseCase get _deleteStudent => ref.read(deleteStudentUseCaseProvider);

  /// Fetch page 1 (or refresh). Defaults to the current search query.
  Future<void> fetchStudents({String? search}) async {
    search ??= ref.read(studentSearchProvider);
    final requestId = ++_requestId;
    state = state.copyWith(isLoading: true, error: null);
    try {
      final result = await _getStudents(page: 1, search: search);
      if (requestId != _requestId) return;
      state = state.copyWith(
        students: result.students,
        isLoading: false,
        currentPage: 1,
        lastPage: result.lastPage,
        total: result.total,
      );
    } catch (e) {
      if (requestId != _requestId) return;
      state = state.copyWith(isLoading: false, error: e.toString());
    }
  }

  /// Append next page (infinite scroll)
  Future<void> loadMore() async {
    if (!state.hasMore || state.isLoadingMore || state.isLoading) return;
    final search = ref.read(studentSearchProvider);
    final requestId = _requestId;
    state = state.copyWith(isLoadingMore: true);
    try {
      final result =
          await _getStudents(page: state.currentPage + 1, search: search);
      if (requestId != _requestId) return;
      state = state.copyWith(
        students: [...state.students, ...result.students],
        isLoadingMore: false,
        currentPage: state.currentPage + 1,
        lastPage: result.lastPage,
        total: result.total,
      );
    } catch (e) {
      if (requestId != _requestId) return;
      state = state.copyWith(isLoadingMore: false, error: e.toString());
    }
  }

  Future<Student> createStudent(Map<String, dynamic> data) async {
    final student = await _createStudent(data);
    // Prepend the server-confirmed record
    state = state.copyWith(
      students: [student, ...state.students],
      total: state.total + 1,
    );
    return student;
  }

  Future<Student> updateStudent(int id, Map<String, dynamic> data) async {
    final updated = await _updateStudent(id, data);
    state = state.copyWith(
      students: state.students.map((s) => s.id == id ? updated : s).toList(),
    );
    ref.invalidate(studentByIdProvider(id));
    return updated;
  }

  /// Optimistic delete — removes from list immediately, restores on failure
  Future<void> deleteStudent(int id) async {
    final prevStudents = state.students;
    final prevTotal = state.total;
    state = state.copyWith(
      students: state.students.where((s) => s.id != id).toList(),
      total: state.total - 1,
    );
    try {
      await _deleteStudent(id);
    } catch (e) {
      // Restore on failure
      state = state.copyWith(students: prevStudents, total: prevTotal);
      rethrow;
    }
  }
}

final studentListProvider =
    AutoDisposeNotifierProvider<StudentListNotifier, StudentListState>(
  StudentListNotifier.new,
);

// ── Single student lookups ───────────────────────────────────
/// Returns a student from the loaded list (no extra API call).
final singleStudentProvider =
    Provider.autoDispose.family<Student?, int>((ref, id) {
  final students = ref.watch(studentListProvider).students;
  for (final s in students) {
    if (s.id == id) return s;
  }
  return null;
});

/// Fetches a student from the API when it is not in the loaded list.
final studentByIdProvider =
    FutureProvider.autoDispose.family<Student, int>((ref, id) {
  return ref.watch(studentRepositoryProvider).getStudent(id);
});

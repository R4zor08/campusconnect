import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:campusconnect_mobile/core/errors/app_exception.dart';
import 'package:campusconnect_mobile/features/students/domain/entities/student.dart';
import 'package:campusconnect_mobile/features/students/domain/repositories/student_repository.dart';
import 'package:campusconnect_mobile/features/students/presentation/providers/student_provider.dart';

/// In-memory repository: 25 students, 10 per page, optional failures.
class FakeStudentRepository implements StudentRepository {
  final List<Student> data = List.generate(
    25,
    (i) => Student(
      id: i + 1,
      name: i == 0 ? 'Juan dela Cruz' : 'Student ${i + 1}',
      email: 's${i + 1}@nemsu.edu.ph',
      course: 'BSIT',
      yearLevel: 1,
      createdAt: DateTime(2025, 1, 1),
    ),
  );
  bool failDelete = false;
  bool failFetch = false;

  @override
  Future<({List<Student> students, int total, int lastPage})> getStudents({
    int page = 1,
    String? search,
  }) async {
    if (failFetch) throw const NetworkException('No internet connection.');
    final filtered = (search == null || search.isEmpty)
        ? data
        : data.where((s) => s.name.toLowerCase().contains(search.toLowerCase())).toList();
    final start = (page - 1) * 10;
    final pageItems = filtered.skip(start).take(10).toList();
    return (
      students: pageItems,
      total: filtered.length,
      lastPage: (filtered.length / 10).ceil().clamp(1, 1 << 30),
    );
  }

  @override
  Future<Student> getStudent(int id) async => data.firstWhere((s) => s.id == id);

  @override
  Future<Student> createStudent(Map<String, dynamic> body) async {
    final s = Student(
      id: 100,
      name: body['name'] as String,
      email: body['email'] as String,
      course: body['course'] as String,
      yearLevel: body['year_level'] as int,
      createdAt: DateTime(2025, 2, 1),
    );
    data.insert(0, s);
    return s;
  }

  @override
  Future<Student> updateStudent(int id, Map<String, dynamic> body) async {
    final i = data.indexWhere((s) => s.id == id);
    data[i] = data[i].copyWith(name: body['name'] as String?);
    return data[i];
  }

  @override
  Future<void> deleteStudent(int id) async {
    if (failDelete) throw const ServerException('Server error');
    data.removeWhere((s) => s.id == id);
  }
}

void main() {
  late FakeStudentRepository repo;
  late ProviderContainer container;
  late ProviderSubscription<StudentListState> sub;

  setUp(() async {
    repo = FakeStudentRepository();
    container = ProviderContainer(
      overrides: [studentRepositoryProvider.overrideWithValue(repo)],
    );
    // Keep the autoDispose notifier alive and let its initial fetch finish.
    sub = container.listen(studentListProvider, (_, __) {});
    await Future<void>.delayed(Duration.zero);
    await Future<void>.delayed(Duration.zero);
  });

  tearDown(() {
    sub.close();
    container.dispose();
  });

  StudentListState state() => container.read(studentListProvider);
  StudentListNotifier notifier() => container.read(studentListProvider.notifier);

  test('initial fetch loads the first page', () {
    expect(state().isLoading, isFalse);
    expect(state().students.length, 10);
    expect(state().total, 25);
    expect(state().hasMore, isTrue);
  });

  test('loadMore appends the next page until the last page', () async {
    await notifier().loadMore();
    expect(state().students.length, 20);
    await notifier().loadMore();
    expect(state().students.length, 25);
    expect(state().hasMore, isFalse);
  });

  test('search fetch filters results', () async {
    container.read(studentSearchProvider.notifier).state = 'juan';
    await notifier().fetchStudents(search: 'juan');
    expect(state().students.single.name, 'Juan dela Cruz');
    expect(state().total, 1);
  });

  test('fetch failure exposes an error message', () async {
    repo.failFetch = true;
    await notifier().fetchStudents();
    expect(state().error, 'No internet connection.');
    expect(state().isLoading, isFalse);
  });

  test('createStudent prepends the new student and bumps total', () async {
    await notifier().createStudent({
      'name': 'New Student',
      'email': 'new@nemsu.edu.ph',
      'course': 'BSCS',
      'year_level': 1,
    });
    expect(state().students.first.name, 'New Student');
    expect(state().total, 26);
  });

  test('updateStudent replaces the student in the list', () async {
    await notifier().updateStudent(1, {'name': 'Juan Updated'});
    expect(state().students.firstWhere((s) => s.id == 1).name, 'Juan Updated');
  });

  test('deleteStudent removes the student optimistically', () async {
    await notifier().deleteStudent(1);
    expect(state().students.any((s) => s.id == 1), isFalse);
    expect(state().total, 24);
  });

  test('deleteStudent rolls back on failure', () async {
    repo.failDelete = true;
    await expectLater(notifier().deleteStudent(1), throwsA(isA<ServerException>()));
    expect(state().students.any((s) => s.id == 1), isTrue);
    expect(state().students.length, 10);
    expect(state().total, 25);
  });
}

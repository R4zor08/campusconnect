import 'package:flutter_test/flutter_test.dart';
import 'package:mockito/annotations.dart';
import 'package:mockito/mockito.dart';
import 'package:campusconnect_mobile/core/errors/app_exception.dart';
import 'package:campusconnect_mobile/features/students/data/datasources/student_local_ds.dart';
import 'package:campusconnect_mobile/features/students/data/datasources/student_remote_ds.dart';
import 'package:campusconnect_mobile/features/students/data/models/student_model.dart';
import 'package:campusconnect_mobile/features/students/data/repositories/student_repository_impl.dart';

@GenerateMocks([StudentRemoteDataSource, StudentLocalDataSource])
import 'student_repository_test.mocks.dart';

void main() {
  late MockStudentRemoteDataSource mockRemote;
  late MockStudentLocalDataSource mockLocal;
  late StudentRepositoryImpl repo;

  setUp(() {
    mockRemote = MockStudentRemoteDataSource();
    mockLocal = MockStudentLocalDataSource();
    repo = StudentRepositoryImpl(remote: mockRemote, local: mockLocal);
  });

  final fakeModel = StudentModel(
    id: 1,
    name: 'Juan dela Cruz',
    email: 'juan@nemsu.edu.ph',
    course: 'BSCS',
    yearLevel: 2,
    createdAt: DateTime(2025, 1, 10),
  );

  group('getStudents', () {
    test('returns students from remote and caches them', () async {
      when(mockRemote.getStudents(page: 1)).thenAnswer(
          (_) async => {'students': [fakeModel], 'total': 1, 'last_page': 1});
      when(mockLocal.cacheStudents([fakeModel])).thenAnswer((_) async {});

      final result = await repo.getStudents();

      expect(result.students.length, 1);
      expect(result.students.first.name, 'Juan dela Cruz');
      expect(result.total, 1);
      verify(mockLocal.cacheStudents([fakeModel])).called(1);
    });

    test('does not overwrite the cache for search results', () async {
      when(mockRemote.getStudents(page: 1, search: 'juan')).thenAnswer(
          (_) async => {'students': [fakeModel], 'total': 1, 'last_page': 1});

      await repo.getStudents(search: 'juan');

      verifyNever(mockLocal.cacheStudents(any));
    });

    test('returns cached students when network fails', () async {
      when(mockRemote.getStudents(page: 1))
          .thenThrow(const NetworkException('No internet'));
      when(mockLocal.getCachedStudents()).thenAnswer((_) async => [fakeModel]);

      final result = await repo.getStudents();

      expect(result.students.length, 1);
      expect(result.students.first.name, 'Juan dela Cruz');
      expect(result.lastPage, 1);
    });

    test('rethrows NetworkException when cache is also empty', () async {
      when(mockRemote.getStudents(page: 1))
          .thenThrow(const NetworkException('No internet'));
      when(mockLocal.getCachedStudents()).thenAnswer((_) async => []);

      expect(() => repo.getStudents(), throwsA(isA<NetworkException>()));
    });

    test('rethrows NetworkException for later pages without using cache', () async {
      when(mockRemote.getStudents(page: 2))
          .thenThrow(const NetworkException('No internet'));

      expect(() => repo.getStudents(page: 2), throwsA(isA<NetworkException>()));
      verifyNever(mockLocal.getCachedStudents());
    });
  });

  group('create / update', () {
    test('createStudent stores the new record in the cache', () async {
      when(mockRemote.createStudent(any)).thenAnswer((_) async => fakeModel);
      when(mockLocal.putStudent(fakeModel)).thenAnswer((_) async {});

      final student = await repo.createStudent({'name': 'Juan dela Cruz'});

      expect(student.id, 1);
      verify(mockLocal.putStudent(fakeModel)).called(1);
    });

    test('updateStudent propagates validation errors', () async {
      when(mockRemote.updateStudent(1, any)).thenThrow(
        const ClientException('The given data was invalid.', 422,
            errors: {'email': ['This email is already registered.']}),
      );

      expect(
        () => repo.updateStudent(1, {'email': 'taken@nemsu.edu.ph'}),
        throwsA(isA<ClientException>()
            .having((e) => e.statusCode, 'statusCode', 422)),
      );
    });
  });

  group('deleteStudent', () {
    test('calls remote delete and removes from local cache', () async {
      when(mockRemote.deleteStudent(1)).thenAnswer((_) async {});
      when(mockLocal.removeStudent(1)).thenAnswer((_) async {});

      await repo.deleteStudent(1);

      verify(mockRemote.deleteStudent(1)).called(1);
      verify(mockLocal.removeStudent(1)).called(1);
    });

    test('keeps the cache untouched when remote delete fails', () async {
      when(mockRemote.deleteStudent(1))
          .thenThrow(const ServerException('Server error'));

      await expectLater(repo.deleteStudent(1), throwsA(isA<ServerException>()));
      verifyNever(mockLocal.removeStudent(any));
    });
  });
}

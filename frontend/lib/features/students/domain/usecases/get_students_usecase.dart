import '../entities/student.dart';
import '../repositories/student_repository.dart';

class GetStudentsUseCase {
  final StudentRepository _repo;
  GetStudentsUseCase(this._repo);

  Future<({List<Student> students, int total, int lastPage})> call({
    int page = 1,
    String? search,
  }) =>
      _repo.getStudents(page: page, search: search);
}

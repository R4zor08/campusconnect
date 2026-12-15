import '../entities/student.dart';
import '../repositories/student_repository.dart';

class UpdateStudentUseCase {
  final StudentRepository _repo;
  UpdateStudentUseCase(this._repo);

  Future<Student> call(int id, Map<String, dynamic> data) =>
      _repo.updateStudent(id, data);
}

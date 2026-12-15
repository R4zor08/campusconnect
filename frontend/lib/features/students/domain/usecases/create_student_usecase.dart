import '../entities/student.dart';
import '../repositories/student_repository.dart';

class CreateStudentUseCase {
  final StudentRepository _repo;
  CreateStudentUseCase(this._repo);

  Future<Student> call(Map<String, dynamic> data) => _repo.createStudent(data);
}

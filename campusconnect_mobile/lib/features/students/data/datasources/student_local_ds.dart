// Hive box used as an offline cache. Data is refreshed on successful API calls
// and served stale when the network is unavailable.
import 'package:hive_flutter/hive_flutter.dart';
import '../models/student_model.dart';

class StudentLocalDataSource {
  static const boxName = 'students_cache';

  Future<Box<StudentModel>> _box() async => Hive.isBoxOpen(boxName)
      ? Hive.box<StudentModel>(boxName)
      : await Hive.openBox<StudentModel>(boxName);

  Future<List<StudentModel>> getCachedStudents() async {
    final box = await _box();
    final list = box.values.toList()
      ..sort((a, b) => b.createdAt.compareTo(a.createdAt));
    return list;
  }

  Future<void> cacheStudents(List<StudentModel> students) async {
    final box = await _box();
    await box.clear();
    final map = {for (final s in students) s.id: s};
    await box.putAll(map);
  }

  Future<void> putStudent(StudentModel student) async {
    final box = await _box();
    await box.put(student.id, student);
  }

  Future<void> removeStudent(int id) async {
    final box = await _box();
    await box.delete(id);
  }
}

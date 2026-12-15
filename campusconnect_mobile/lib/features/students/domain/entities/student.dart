class Student {
  final int id;
  final String name;
  final String email;
  final String course;
  final int yearLevel;
  final String? studentNumber;
  final DateTime createdAt;

  const Student({
    required this.id,
    required this.name,
    required this.email,
    required this.course,
    required this.yearLevel,
    this.studentNumber,
    required this.createdAt,
  });

  Student copyWith({
    int? id,
    String? name,
    String? email,
    String? course,
    int? yearLevel,
    String? studentNumber,
    DateTime? createdAt,
  }) =>
      Student(
        id: id ?? this.id,
        name: name ?? this.name,
        email: email ?? this.email,
        course: course ?? this.course,
        yearLevel: yearLevel ?? this.yearLevel,
        studentNumber: studentNumber ?? this.studentNumber,
        createdAt: createdAt ?? this.createdAt,
      );
}

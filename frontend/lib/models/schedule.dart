// lib/models/schedule.dart
class ScheduleData {
  final Map<String, dynamic> student;
  final List<DaySchedule> weeklySchedule;
  final Map<String, dynamic> summary;

  const ScheduleData({
    required this.student,
    required this.weeklySchedule,
    required this.summary,
  });

  factory ScheduleData.fromJson(Map<String, dynamic> json) => ScheduleData(
    student: json["student"] as Map<String, dynamic>,
    weeklySchedule: (json["weekly_schedule"] as List)
        .map((d) => DaySchedule.fromJson(d as Map<String, dynamic>))
        .toList(),
    summary: json["summary"] as Map<String, dynamic>,
  );

  Map<String, dynamic> toJson() {
    return {
      "student": student,
      "weekly_schedule": weeklySchedule.map((d) => d.toJson()).toList(),
      "summary": summary,
    };
  }
}

class DaySchedule {
  final String day;
  final List<Map<String, dynamic>> classes;

  const DaySchedule({
    required this.day,
    required this.classes,
  });

  factory DaySchedule.fromJson(Map<String, dynamic> json) => DaySchedule(
    day: json["day"] as String,
    classes: (json["classes"] as List).map((c) => Map<String, dynamic>.from(c as Map)).toList(),
  );

  Map<String, dynamic> toJson() {
    return {
      "day": day,
      "classes": classes,
    };
  }
}

class ScheduleEntry {
  final int id;
  final int userId;
  final String subjectCode;
  final String subjectName;
  final String instructor;
  final String room;
  final String day;
  final String timeStart;
  final String timeEnd;
  final int units;
  final String section;
  final String type;
  final String semester;
  final String schoolYear;

  const ScheduleEntry({
    required this.id,
    required this.userId,
    required this.subjectCode,
    required this.subjectName,
    required this.instructor,
    required this.room,
    required this.day,
    required this.timeStart,
    required this.timeEnd,
    required this.units,
    required this.section,
    required this.type,
    required this.semester,
    required this.schoolYear,
  });

  factory ScheduleEntry.fromJson(Map<String, dynamic> json) => ScheduleEntry(
        id: json["id"] as int,
        userId: json["user_id"] as int,
        subjectCode: json["subject_code"] as String,
        subjectName: json["subject_name"] as String,
        instructor: json["instructor"] as String,
        room: json["room"] as String,
        day: json["day"] as String,
        timeStart: json["time_start"] as String,
        timeEnd: json["time_end"] as String,
        units: json["units"] as int? ?? 3,
        section: json["section"] as String? ?? "A",
        type: json["type"] as String? ?? "Lecture",
        semester: json["semester"] as String? ?? "1st",
        schoolYear: json["school_year"] as String? ?? "2025-2026",
      );

  factory ScheduleEntry.fromClassMap(
    Map<String, dynamic> json,
    int userId,
  ) =>
      ScheduleEntry(
        id: json["id"] as int,
        userId: userId,
        subjectCode: json["subject_code"]?.toString() ?? "",
        subjectName: json["subject_name"]?.toString() ?? "",
        instructor: json["instructor"]?.toString() ?? "",
        room: json["room"]?.toString() ?? "",
        day: json["day"]?.toString() ?? "Monday",
        timeStart: json["time_start"]?.toString() ?? "",
        timeEnd: json["time_end"]?.toString() ?? "",
        units: json["units"] as int? ?? 3,
        section: json["section"]?.toString() ?? "A",
        type: json["type"]?.toString() ?? "Lecture",
        semester: json["semester"]?.toString() ?? "1st",
        schoolYear: json["school_year"]?.toString() ?? "2025-2026",
      );

  Map<String, dynamic> toPayload({bool includeUserId = true}) {
    return {
      if (includeUserId) "user_id": userId,
      "subject_code": subjectCode,
      "subject_name": subjectName,
      "instructor": instructor,
      "room": room,
      "day": day,
      "time_start": _normalizeTime(timeStart),
      "time_end": _normalizeTime(timeEnd),
      "units": units,
      "section": section,
      "type": type,
      "semester": semester,
      "school_year": schoolYear,
    };
  }

  static String _normalizeTime(String t) {
    if (t.length == 5) return "$t:00";
    return t;
  }
}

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

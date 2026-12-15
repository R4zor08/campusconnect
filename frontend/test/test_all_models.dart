// test/test_all_models.dart
// Verification tests for Module 13 models
import "package:campusconnect_mobile/models/announcement.dart";
import "package:campusconnect_mobile/models/event.dart";
import "package:campusconnect_mobile/models/schedule.dart";
import "package:campusconnect_mobile/models/notification.dart";

void main() {
  print("=================================================");
  print("  CampusConnect Module 13 - Model Unit Tests");
  print("=================================================\n");

  testAnnouncement();
  testEvent();
  testSchedule();
  testNotification();

  print("\n=================================================");
  print("  ALL MODEL TESTS PASSED SUCCESSFULLY! (4/4)");
  print("=================================================");
}

void testAnnouncement() {
  print("[Test 1] Announcement.fromJson()...");
  final json = {
    "id": 1,
    "title": "Midterm Examination Schedule Released",
    "body": "The schedule for Midterm Examinations is now posted.",
    "category": "Academic",
    "priority": "high",
    "is_pinned": true,
    "expires_at": "2026-11-15 23:59:59",
    "user": {
      "id": 1,
      "name": "System Administrator",
      "role": "admin"
    },
    "created_at": "2026-10-25 08:30:00"
  };

  final a = Announcement.fromJson(json);
  assert(a.id == 1, "id mismatch");
  assert(a.title == "Midterm Examination Schedule Released", "title mismatch");
  assert(a.priority == "high", "priority mismatch");
  assert(a.isPinned == true, "isPinned mismatch");
  assert(a.user?["role"] == "admin", "user role mismatch");
  assert(a.createdAt == "2026-10-25 08:30:00", "created_at mismatch");

  // Test nullable & default priority / pinned
  final fallback = Announcement.fromJson({
    "id": 2,
    "title": "Library Notice",
    "body": "Library open until 8pm",
    "category": "Facility",
    "created_at": "2026-10-26"
  });
  assert(fallback.priority == "medium", "default priority should be medium");
  assert(fallback.isPinned == false, "default isPinned should be false");
  assert(fallback.user == null, "user should be null");

  print("  ✓ Announcement parsing & defaults verified!");
}

void testEvent() {
  print("[Test 2] Event.fromJson()...");
  final json = {
    "id": 10,
    "title": "Tech Summit 2026",
    "description": "Annual computer science convention.",
    "location": "Main Auditorium",
    "date": "2026-11-20",
    "time_start": "09:00:00",
    "category": "Technology",
    "capacity": 250,
    "rsvp_count": 180,
    "seats_available": 70,
    "is_full": false,
    "is_free": true,
    "organizer": {
      "id": 2,
      "name": "Prof. Maria Santos",
      "department": "CITE"
    }
  };

  final e = Event.fromJson(json);
  assert(e.id == 10, "id mismatch");
  assert(e.title == "Tech Summit 2026", "title mismatch");
  assert(e.capacity == 250, "capacity mismatch");
  assert(e.rsvpCount == 180, "rsvpCount mismatch");
  assert(e.seatsAvailable == 70, "seatsAvailable mismatch");
  assert(e.isFull == false, "isFull mismatch");
  assert(e.isFree == true, "isFree mismatch");
  assert(e.organizer?["name"] == "Prof. Maria Santos", "organizer name mismatch");

  print("  ✓ Event parsing verified!");
}

void testSchedule() {
  print("[Test 3] ScheduleData.fromJson() & DaySchedule...");
  final json = {
    "student": {
      "id": 3,
      "name": "Juan dela Cruz",
      "student_id": "2021-00123"
    },
    "weekly_schedule": [
      {
        "day": "Monday",
        "classes": [
          {
            "subject_code": "CS301",
            "subject_name": "Mobile Computing",
            "room": "CL2",
            "time_start": "08:00",
            "time_end": "10:00",
            "instructor": "Prof. Maria Santos"
          },
          {
            "subject_code": "CS302",
            "subject_name": "Web Systems",
            "room": "CL3",
            "time_start": "10:30",
            "time_end": "12:30",
            "instructor": "Engr. Reyes"
          }
        ]
      },
      {
        "day": "Wednesday",
        "classes": [
          {
            "subject_code": "CS301",
            "subject_name": "Mobile Computing",
            "room": "CL2",
            "time_start": "08:00",
            "time_end": "10:00",
            "instructor": "Prof. Maria Santos"
          }
        ]
      }
    ],
    "summary": {
      "total_subjects": 2,
      "total_units": 6,
      "school_year": "2026-2027",
      "semester": "1st"
    }
  };

  final s = ScheduleData.fromJson(json);
  assert(s.student["name"] == "Juan dela Cruz", "student name mismatch");
  assert(s.weeklySchedule.length == 2, "weeklySchedule length mismatch");
  assert(s.weeklySchedule[0].day == "Monday", "first day mismatch");
  assert(s.weeklySchedule[0].classes.length == 2, "Monday classes count mismatch");
  assert(s.weeklySchedule[0].classes[0]["subject_code"] == "CS301", "class code mismatch");
  assert(s.summary["total_units"] == 6, "summary total units mismatch");

  print("  ✓ Nested ScheduleData & DaySchedule parsing verified!");
}

void testNotification() {
  print("[Test 4] AppNotification.fromJson()...");
  final json = {
    "id": 101,
    "title": "RSVP Confirmed",
    "message": "You are registered for Tech Summit 2026.",
    "type": "event",
    "is_read": false,
    "read_at": null,
    "created_at": "2026-10-27 14:00:00"
  };

  final n = AppNotification.fromJson(json);
  assert(n.id == 101, "id mismatch");
  assert(n.title == "RSVP Confirmed", "title mismatch");
  assert(n.isRead == false, "isRead mismatch");
  assert(n.readAt == null, "readAt should be null");

  final readJson = {
    "id": 102,
    "title": "Grade Available",
    "message": "CS301 Midterm grade is now posted.",
    "type": "grade",
    "is_read": true,
    "read_at": "2026-10-27 16:30:00",
    "created_at": "2026-10-27 15:00:00"
  };
  final nRead = AppNotification.fromJson(readJson);
  assert(nRead.isRead == true, "isRead mismatch");
  assert(nRead.readAt == "2026-10-27 16:30:00", "readAt mismatch");

  print("  ✓ AppNotification parsing verified!");
}

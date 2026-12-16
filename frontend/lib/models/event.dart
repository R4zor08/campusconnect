// lib/models/event.dart
class Event {
  final int id;
  final int? userId;
  final String title;
  final String description;
  final String location;
  final String date;
  final String timeStart;
  final String? timeEnd;
  final String category;
  final String? status;
  final int capacity;
  final int rsvpCount;
  final int seatsAvailable;
  final bool isFull;
  final bool isFree;
  final bool hasRsvped;
  final Map<String, dynamic>? organizer;

  const Event({
    required this.id,
    this.userId,
    required this.title,
    required this.description,
    required this.location,
    required this.date,
    required this.timeStart,
    this.timeEnd,
    required this.category,
    this.status,
    required this.capacity,
    required this.rsvpCount,
    required this.seatsAvailable,
    required this.isFull,
    required this.isFree,
    this.hasRsvped = false,
    this.organizer,
  });

  factory Event.fromJson(Map<String, dynamic> json) {
    final organizer = json["organizer"] as Map<String, dynamic>?;
    final userId = json["user_id"] as int? ??
        (organizer != null ? organizer["id"] as int? : null);
    return Event(
    id: json["id"] as int,
    userId: userId,
    title: json["title"] as String,
    description: json["description"] as String,
    location: json["location"] as String,
    date: json["date"] is String
        ? json["date"] as String
        : json["date"].toString(),
    timeStart: json["time_start"] as String,
    timeEnd: json["time_end"] as String?,
    category: json["category"] as String,
    status: json["status"] as String?,
    capacity: json["capacity"] as int? ?? 100,
    rsvpCount: json["rsvp_count"] as int? ?? 0,
    seatsAvailable: json["seats_available"] as int? ?? 0,
    isFull: json["is_full"] as bool? ?? false,
    isFree: json["is_free"] as bool? ?? true,
    hasRsvped: json["has_rsvped"] as bool? ?? false,
    organizer: organizer,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      "id": id,
      "user_id": userId,
      "title": title,
      "description": description,
      "location": location,
      "date": date,
      "time_start": timeStart,
      if (timeEnd != null) "time_end": timeEnd,
      "category": category,
      if (status != null) "status": status,
      "capacity": capacity,
      "rsvp_count": rsvpCount,
      "seats_available": seatsAvailable,
      "is_full": isFull,
      "is_free": isFree,
      "has_rsvped": hasRsvped,
      "organizer": organizer,
    };
  }

  Event copyWith({bool? hasRsvped, int? rsvpCount}) => Event(
        id: id,
        userId: userId,
        title: title,
        description: description,
        location: location,
        date: date,
        timeStart: timeStart,
        timeEnd: timeEnd,
        category: category,
        status: status,
        capacity: capacity,
        rsvpCount: rsvpCount ?? this.rsvpCount,
        seatsAvailable: seatsAvailable,
        isFull: isFull,
        isFree: isFree,
        hasRsvped: hasRsvped ?? this.hasRsvped,
        organizer: organizer,
      );
}

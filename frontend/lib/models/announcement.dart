// lib/models/announcement.dart
class Announcement {
  final int id;
  final String title;
  final String body;
  final String category;
  final String priority;
  final bool isPinned;
  final String? expiresAt;
  final Map<String, dynamic>? user; // poster: {id, name, role}
  final String createdAt;

  const Announcement({
    required this.id,
    required this.title,
    required this.body,
    required this.category,
    required this.priority,
    required this.isPinned,
    this.expiresAt,
    this.user,
    required this.createdAt,
  });

  // fromJson: Map<String, dynamic> (raw decoded JSON) -> Announcement
  factory Announcement.fromJson(Map<String, dynamic> json) {
    return Announcement(
      id: json["id"] as int,
      title: json["title"] as String,
      body: json["body"] as String,
      category: json["category"] as String,
      priority: json["priority"] as String? ?? "medium",
      isPinned: json["is_pinned"] as bool? ?? false,
      expiresAt: json["expires_at"] as String?,
      user: json["user"] as Map<String, dynamic>?,
      createdAt: json["created_at"] as String,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      "id": id,
      "title": title,
      "body": body,
      "category": category,
      "priority": priority,
      "is_pinned": isPinned,
      "expires_at": expiresAt,
      "user": user,
      "created_at": createdAt,
    };
  }
}

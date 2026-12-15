// lib/models/notification.dart
class AppNotification {
  final int id;
  final String title;
  final String message;
  final String type;
  final bool isRead;
  final String? readAt;
  final String createdAt;

  const AppNotification({
    required this.id,
    required this.title,
    required this.message,
    required this.type,
    required this.isRead,
    this.readAt,
    required this.createdAt,
  });

  factory AppNotification.fromJson(Map<String, dynamic> json) => AppNotification(
    id: json["id"] as int,
    title: json["title"] as String,
    message: json["message"] as String,
    type: json["type"] as String,
    isRead: json["is_read"] as bool? ?? false,
    readAt: json["read_at"] as String?,
    createdAt: json["created_at"] as String,
  );

  Map<String, dynamic> toJson() {
    return {
      "id": id,
      "title": title,
      "message": message,
      "type": type,
      "is_read": isRead,
      "read_at": readAt,
      "created_at": createdAt,
    };
  }
}

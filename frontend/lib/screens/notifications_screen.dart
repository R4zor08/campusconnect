// lib/screens/notifications_screen.dart
import "package:flutter/material.dart";
import "package:dio/dio.dart";
import "../services/api_service.dart";
import "../models/notification.dart";

class NotificationsScreen extends StatefulWidget {
  final VoidCallback? onNotificationRead; // callback to update HomeScreen badge

  const NotificationsScreen({super.key, this.onNotificationRead});

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  bool _isLoading = true;
  String? _error;
  List<AppNotification> _notifications = [];
  int _unreadCount = 0;

  @override
  void initState() {
    super.initState();
    _loadNotifications();
  }

  Future<void> _loadNotifications() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });

    try {
      final result = await ApiService().getNotifications();
      if (!mounted) return;
      final list = (result["notifications"] as List)
          .map((j) => AppNotification.fromJson(j as Map<String, dynamic>))
          .toList();
      setState(() {
        _notifications = list;
        _unreadCount = result["unread_count"] as int? ?? 0;
        _isLoading = false;
      });
    } on DioException catch (e) {
      if (!mounted) return;
      String message;
      if (e.type == DioExceptionType.connectionError) {
        message = "No internet connection. Check your WiFi.";
      } else if (e.response != null) {
        message = e.response?.data["message"]?.toString() ??
            "Could not load notifications (${e.response?.statusCode}).";
      } else {
        message = e.message ?? "Connection failed. Please try again.";
      }
      setState(() {
        _error = message;
        _isLoading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.toString();
        _isLoading = false;
      });
    }
  }

  Future<void> _markAsRead(AppNotification n) async {
    if (n.isRead) return; // already read — do nothing

    // Store previous state for rollback if needed
    final previousNotification = n;
    final previousCount = _unreadCount;

    // Optimistic update — update local list without re-fetching
    setState(() {
      final idx = _notifications.indexWhere((x) => x.id == n.id);
      if (idx != -1) {
        _notifications[idx] = AppNotification(
          id: n.id,
          title: n.title,
          message: n.message,
          type: n.type,
          isRead: true, // mark as read
          readAt: DateTime.now().toIso8601String(),
          createdAt: n.createdAt,
        );
        _unreadCount = (_unreadCount - 1).clamp(0, 999);
      }
    });

    widget.onNotificationRead?.call(); // update HomeScreen badge

    try {
      await ApiService().markNotificationRead(n.id);
    } on DioException catch (e) {
      // Rollback on network failure
      if (mounted) {
        setState(() {
          final idx = _notifications.indexWhere((x) => x.id == n.id);
          if (idx != -1) {
            _notifications[idx] = previousNotification;
            _unreadCount = previousCount;
          }
        });
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              e.response?.data["message"]?.toString() ?? "Failed to mark as read.",
            ),
          ),
        );
      }
    } catch (_) {}
  }

  @override
  Widget build(BuildContext context) {
    if (_isLoading) {
      return const Scaffold(
        body: Center(child: CircularProgressIndicator()),
      );
    }

    if (_error != null) {
      return Scaffold(
        body: Center(
          child: Padding(
            padding: const EdgeInsets.all(24.0),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(Icons.error_outline, size: 48, color: Colors.redAccent),
                const SizedBox(height: 12),
                Text(_error!, textAlign: TextAlign.center),
                const SizedBox(height: 16),
                ElevatedButton.icon(
                  onPressed: _loadNotifications,
                  icon: const Icon(Icons.refresh),
                  label: const Text("Retry"),
                ),
              ],
            ),
          ),
        ),
      );
    }

    return Scaffold(
      appBar: AppBar(
        title: Text("Notifications ($_unreadCount unread)"),
      ),
      body: RefreshIndicator(
        onRefresh: _loadNotifications,
        child: _notifications.isEmpty
            ? ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                children: const [
                  SizedBox(height: 120),
                  Center(child: Text("No notifications.")),
                ],
              )
            : ListView.builder(
                itemCount: _notifications.length,
                itemBuilder: (ctx, i) {
                  final n = _notifications[i];
                  return ListTile(
                    tileColor: n.isRead ? null : Colors.blue.shade50,
                    leading: Icon(
                      n.isRead
                          ? Icons.notifications_none
                          : Icons.notifications_active,
                      color: n.isRead ? Colors.grey : Colors.blue,
                    ),
                    title: Text(
                      n.title,
                      style: TextStyle(
                        fontWeight:
                            n.isRead ? FontWeight.normal : FontWeight.bold,
                      ),
                    ),
                    subtitle: Text(
                      n.message,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                    ),
                    trailing: n.isRead
                        ? null
                        : const Icon(Icons.circle, color: Colors.blue, size: 10),
                    onTap: () => _markAsRead(n),
                  );
                },
              ),
      ),
    );
  }
}

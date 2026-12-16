import "package:flutter/material.dart";
import "package:dio/dio.dart";
import "package:go_router/go_router.dart";
import "../models/announcement.dart";
import "../services/api_service.dart";
import "../services/auth_service.dart";
import "../widgets/announcement_card.dart";

class AnnouncementsScreen extends StatefulWidget {
  const AnnouncementsScreen({super.key});

  @override
  State<AnnouncementsScreen> createState() => _AnnouncementsScreenState();
}

class _AnnouncementsScreenState extends State<AnnouncementsScreen> {
  bool _isLoading = true;
  String? _error;
  List<Announcement> _announcements = [];
  String? _selectedCategory;
  bool _isStaff = false;
  bool _isAdmin = false;
  int? _userId;

  @override
  void initState() {
    super.initState();
    _initRole();
    _loadAnnouncements();
  }

  Future<void> _initRole() async {
    final staff = await AuthService().isStaff();
    final admin = await AuthService().isAdmin();
    final uid = await AuthService().getCachedUserId();
    if (!mounted) return;
    setState(() {
      _isStaff = staff;
      _isAdmin = admin;
      _userId = uid;
    });
  }

  Future<void> _loadAnnouncements() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });

    try {
      final data =
          await ApiService().getAnnouncements(category: _selectedCategory);
      if (!mounted) return;
      setState(() {
        _announcements = data;
        _isLoading = false;
      });
    } on DioException catch (e) {
      if (!mounted) return;
      String message;
      if (e.type == DioExceptionType.connectionError) {
        message = "No internet connection. Check your WiFi.";
      } else if (e.response != null) {
        message = e.response?.data["message"]?.toString() ??
            "Could not load announcements (${e.response?.statusCode}).";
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

  bool _canManage(Announcement a) {
    if (_isAdmin) return true;
    if (!_isStaff || _userId == null) return false;
    final posterId = a.user?["id"];
    if (posterId is int) return posterId == _userId;
    if (posterId is String) return int.tryParse(posterId) == _userId;
    return false;
  }

  Future<void> _delete(Announcement a) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text("Delete announcement"),
        content: Text('Delete "${a.title}"?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text("Cancel"),
          ),
          TextButton(
            onPressed: () => Navigator.pop(ctx, true),
            style: TextButton.styleFrom(foregroundColor: Colors.red),
            child: const Text("Delete"),
          ),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    try {
      await ApiService().deleteAnnouncement(a.id);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text("Announcement deleted.")),
      );
      _loadAnnouncements();
    } on DioException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            e.response?.data?["message"]?.toString() ?? "Delete failed.",
          ),
        ),
      );
    }
  }

  Future<void> _openForm([Announcement? a]) async {
    final saved = await context.push<bool>(
      a == null ? "/announcements/create" : "/announcements/${a.id}/edit",
      extra: a,
    );
    if (saved == true) _loadAnnouncements();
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
                  onPressed: _loadAnnouncements,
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
        title: const Text("Announcements"),
      ),
      floatingActionButton: _isStaff
          ? FloatingActionButton(
              onPressed: () => _openForm(),
              child: const Icon(Icons.add),
            )
          : null,
      body: RefreshIndicator(
        onRefresh: _loadAnnouncements,
        child: _announcements.isEmpty
            ? ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                children: const [
                  SizedBox(height: 120),
                  Center(child: Text("No announcements available.")),
                ],
              )
            : ListView.builder(
                padding: const EdgeInsets.all(8),
                itemCount: _announcements.length,
                itemBuilder: (ctx, i) {
                  final a = _announcements[i];
                  final manage = _canManage(a);
                  return AnnouncementCard(
                    announcement: a,
                    onEdit: manage ? () => _openForm(a) : null,
                    onDelete: manage ? () => _delete(a) : null,
                  );
                },
              ),
      ),
    );
  }
}
import "package:flutter/material.dart";
import "package:dio/dio.dart";
import "../services/api_service.dart";
import "../models/announcement.dart";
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

  @override
  void initState() {
    super.initState();
    _loadAnnouncements();
  }

  Future<void> _loadAnnouncements() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });

    try {
      final data = await ApiService().getAnnouncements(category: _selectedCategory);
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
                  return AnnouncementCard(announcement: a);
                },
              ),
      ),
    );
  }
}

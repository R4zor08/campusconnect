import "package:flutter/material.dart";
import "package:dio/dio.dart";
import "package:go_router/go_router.dart";
import "../models/event.dart";
import "../services/api_service.dart";
import "../services/auth_service.dart";
import "../widgets/event_card.dart";

class EventsScreen extends StatefulWidget {
  const EventsScreen({super.key});

  @override
  State<EventsScreen> createState() => _EventsScreenState();
}

class _EventsScreenState extends State<EventsScreen> {
  bool _isLoading = true;
  String? _error;
  List<Event> _events = [];
  final Set<int> _rsvpInProgress = {};
  final Set<int> _rsvpedEventIds = {};
  bool _isStaff = false;
  bool _isAdmin = false;
  int? _userId;

  @override
  void initState() {
    super.initState();
    _initRole();
    _loadEvents();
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

  Future<void> _loadEvents() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });

    try {
      final data = await ApiService().getEvents();
      if (!mounted) return;
      setState(() {
        _events = data;
        _isLoading = false;
      });
    } on DioException catch (e) {
      if (!mounted) return;
      String message;
      if (e.type == DioExceptionType.connectionError) {
        message = "No internet connection. Check your WiFi.";
      } else if (e.response != null) {
        message = e.response?.data["message"]?.toString() ??
            "Could not load events (${e.response?.statusCode}).";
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

  bool _canManage(Event e) {
    if (_isAdmin) return true;
    if (!_isStaff || _userId == null) return false;
    return e.userId == _userId;
  }

  bool _hasRsvped(Event e) => e.hasRsvped || _rsvpedEventIds.contains(e.id);

  Future<void> _rsvp(Event event) async {
    setState(() => _rsvpInProgress.add(event.id));
    try {
      await ApiService().rsvpToEvent(event.id);
      if (!mounted) return;
      setState(() => _rsvpedEventIds.add(event.id));
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text("RSVP confirmed for ${event.title}!")),
      );
      _loadEvents();
    } on DioException catch (e) {
      if (!mounted) return;
      final msg = e.response?.data["message"]?.toString() ?? "RSVP failed.";
      if (e.response?.statusCode == 409) {
        setState(() => _rsvpedEventIds.add(event.id));
      }
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text("Error: ${e.toString()}")),
      );
    } finally {
      if (mounted) {
        setState(() => _rsvpInProgress.remove(event.id));
      }
    }
  }

  Future<void> _cancelRsvp(Event event) async {
    setState(() => _rsvpInProgress.add(event.id));
    try {
      await ApiService().cancelRsvp(event.id);
      if (!mounted) return;
      setState(() => _rsvpedEventIds.remove(event.id));
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text("RSVP cancelled for ${event.title}.")),
      );
      _loadEvents();
    } on DioException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            e.response?.data["message"]?.toString() ?? "Cancel failed.",
          ),
        ),
      );
    } finally {
      if (mounted) {
        setState(() => _rsvpInProgress.remove(event.id));
      }
    }
  }

  Future<void> _delete(Event e) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text("Delete event"),
        content: Text('Delete "${e.title}"?'),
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
      await ApiService().deleteEvent(e.id);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text("Event deleted.")),
      );
      _loadEvents();
    } on DioException catch (ex) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            ex.response?.data?["message"]?.toString() ?? "Delete failed.",
          ),
        ),
      );
    }
  }

  Future<void> _openForm([Event? e]) async {
    final saved = await context.push<bool>(
      e == null ? "/events/create" : "/events/${e.id}/edit",
      extra: e,
    );
    if (saved == true) _loadEvents();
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
                  onPressed: _loadEvents,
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
      appBar: AppBar(title: const Text("Events")),
      floatingActionButton: _isStaff
          ? FloatingActionButton(
              onPressed: () => _openForm(),
              child: const Icon(Icons.add),
            )
          : null,
      body: RefreshIndicator(
        onRefresh: _loadEvents,
        child: _events.isEmpty
            ? ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                children: const [
                  SizedBox(height: 120),
                  Center(child: Text("No upcoming events.")),
                ],
              )
            : ListView.builder(
                padding: const EdgeInsets.symmetric(vertical: 8),
                itemCount: _events.length,
                itemBuilder: (ctx, i) {
                  final e = _events[i];
                  final manage = _canManage(e);
                  final rsvped = _hasRsvped(e);
                  return EventCard(
                    event: e,
                    hasRsvped: rsvped,
                    inProgress: _rsvpInProgress.contains(e.id),
                    onRsvp: rsvped ? null : () => _rsvp(e),
                    onCancelRsvp: rsvped ? () => _cancelRsvp(e) : null,
                    onEdit: manage ? () => _openForm(e) : null,
                    onDelete: manage ? () => _delete(e) : null,
                  );
                },
              ),
      ),
    );
  }
}
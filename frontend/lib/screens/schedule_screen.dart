// lib/screens/schedule_screen.dart
import "package:flutter/material.dart";
import "package:dio/dio.dart";
import "package:go_router/go_router.dart";
import "../models/schedule.dart";
import "../services/api_service.dart";
import "../services/auth_service.dart";

class ScheduleScreen extends StatefulWidget {
  const ScheduleScreen({super.key});

  @override
  State<ScheduleScreen> createState() => _ScheduleScreenState();
}

class _ScheduleScreenState extends State<ScheduleScreen>
    with SingleTickerProviderStateMixin {
  bool _isLoading = true;
  String? _error;
  ScheduleData? _schedule;
  TabController? _tabController;
  bool _isStaff = false;
  int? _manageUserId;

  @override
  void initState() {
    super.initState();
    _bootstrap();
  }

  Future<void> _bootstrap() async {
    final staff = await AuthService().isStaff();
    final uid = await AuthService().getCachedUserId();
    if (!mounted) return;
    setState(() {
      _isStaff = staff;
      _manageUserId = staff ? uid : null;
    });
    await _loadSchedule();
  }

  Future<void> _loadSchedule() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });

    try {
      final ScheduleData data;
      if (_isStaff && _manageUserId != null) {
        data = await ApiService().getManageSchedule(_manageUserId!);
      } else {
        data = await ApiService().getSchedule();
      }
      if (!mounted) return;
      setState(() {
        _schedule = data;
        _isLoading = false;
        _tabController?.dispose();
        _tabController = TabController(
          length: data.weeklySchedule.length,
          vsync: this,
          initialIndex: _getTodayIndex(data.weeklySchedule),
        );
      });
    } on DioException catch (e) {
      if (!mounted) return;
      String message;
      if (e.type == DioExceptionType.connectionError) {
        message = "No internet connection. Check your WiFi.";
      } else if (e.response != null) {
        message = e.response?.data["message"]?.toString() ??
            "Could not load schedule (${e.response?.statusCode}).";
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

  Future<void> _pickManageUser() async {
    final ctrl = TextEditingController(
      text: _manageUserId?.toString() ?? "",
    );
    final id = await showDialog<int>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text("View student schedule"),
        content: TextField(
          controller: ctrl,
          keyboardType: TextInputType.number,
          decoration: const InputDecoration(
            labelText: "User ID",
            border: OutlineInputBorder(),
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx),
            child: const Text("Cancel"),
          ),
          TextButton(
            onPressed: () {
              final parsed = int.tryParse(ctrl.text.trim());
              Navigator.pop(ctx, parsed);
            },
            child: const Text("Load"),
          ),
        ],
      ),
    );
    if (id == null || !mounted) return;
    setState(() => _manageUserId = id);
    _loadSchedule();
  }

  Future<void> _openForm({ScheduleEntry? entry}) async {
    final uid = _manageUserId ??
        _schedule?.student["id"] as int? ??
        await AuthService().getCachedUserId();
    if (uid == null || !mounted) return;
    final saved = entry == null
        ? await context.push<bool>("/schedules/create", extra: uid)
        : await context.push<bool>(
            "/schedules/${entry.id}/edit",
            extra: {"userId": uid, "entry": entry},
          );
    if (saved == true) _loadSchedule();
  }

  Future<void> _deleteEntry(ScheduleEntry entry) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text("Delete class"),
        content: Text('Delete ${entry.subjectCode}?'),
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
      await ApiService().deleteScheduleEntry(entry.id);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text("Schedule entry deleted.")),
      );
      _loadSchedule();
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

  int _getTodayIndex(List<DaySchedule> days) {
    final weekdays = [
      "Monday",
      "Tuesday",
      "Wednesday",
      "Thursday",
      "Friday",
      "Saturday",
      "Sunday"
    ];
    final today = weekdays[DateTime.now().weekday - 1];
    final idx = days.indexWhere((d) => d.day.toLowerCase() == today.toLowerCase());
    return idx == -1 ? 0 : idx;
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
                  onPressed: _loadSchedule,
                  icon: const Icon(Icons.refresh),
                  label: const Text("Retry"),
                ),
              ],
            ),
          ),
        ),
      );
    }

    if (_schedule == null) {
      return const Scaffold(
        body: Center(child: Text("No schedule data.")),
      );
    }

    final days = _schedule!.weeklySchedule;
    final summary = _schedule!.summary;
    final studentUserId = _schedule!.student["id"] as int?;

    return Scaffold(
      appBar: AppBar(
        title: Text("Schedule — ${_schedule!.student["name"]}"),
        actions: [
          if (_isStaff)
            IconButton(
              icon: const Icon(Icons.person_search),
              tooltip: "Manage by user ID",
              onPressed: _pickManageUser,
            ),
        ],
        bottom: days.isNotEmpty && _tabController != null
            ? TabBar(
                controller: _tabController,
                isScrollable: true,
                tabs: days
                    .map((d) => Tab(
                          text: d.day.length >= 3 ? d.day.substring(0, 3) : d.day,
                        ))
                    .toList(),
              )
            : null,
      ),
      floatingActionButton: _isStaff && studentUserId != null
          ? FloatingActionButton(
              onPressed: () {
                setState(() => _manageUserId = studentUserId);
                _openForm();
              },
              child: const Icon(Icons.add),
            )
          : null,
      body: Column(
        children: [
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(12),
            color: Colors.blue.shade50,
            child: Text(
              "${summary["total_subjects"] ?? 0} subjects · ${summary["total_units"] ?? 0} units · ${summary["school_year"] ?? ""} ${summary["semester"] ?? ""} Sem",
              textAlign: TextAlign.center,
              style: TextStyle(
                fontWeight: FontWeight.w600,
                color: Colors.blue.shade900,
              ),
            ),
          ),
          Expanded(
            child: days.isEmpty || _tabController == null
                ? const Center(child: Text("No schedule entries."))
                : TabBarView(
                    controller: _tabController,
                    children: days.map((day) => _buildDayView(day)).toList(),
                  ),
          ),
        ],
      ),
    );
  }

  Widget _buildDayView(DaySchedule day) {
    if (day.classes.isEmpty) {
      return const Center(child: Text("No classes on this day."));
    }
    final uid = _schedule?.student["id"] as int? ?? _manageUserId ?? 0;
    return ListView.builder(
      padding: const EdgeInsets.all(8),
      itemCount: day.classes.length,
      itemBuilder: (ctx, i) {
        final c = day.classes[i];
        final code = c["subject_code"]?.toString() ?? "SUBJ";
        final avatarText = code.length >= 2 ? code.substring(0, 2) : code;
        ScheduleEntry? entry;
        if (c["id"] is int) {
          final row = Map<String, dynamic>.from(c);
          row['day'] ??= day.day;
          entry = ScheduleEntry.fromClassMap(row, uid);
        }
        return Card(
          child: ListTile(
            leading: CircleAvatar(
              backgroundColor: Colors.blue.shade100,
              child: Text(
                avatarText,
                style: const TextStyle(fontWeight: FontWeight.bold, color: Colors.blue),
              ),
            ),
            title: Text(
              c["subject_name"]?.toString() ?? code,
              style: const TextStyle(fontWeight: FontWeight.bold),
            ),
            subtitle: Text("${c["room"]} · ${c["time_start"]}-${c["time_end"]}"),
            trailing: _isStaff && entry != null
                ? PopupMenuButton<String>(
                    onSelected: (v) {
                      final e = entry;
                      if (e == null) return;
                      if (v == 'edit') _openForm(entry: e);
                      if (v == 'delete') _deleteEntry(e);
                    },
                    itemBuilder: (_) => const [
                      PopupMenuItem(value: 'edit', child: Text('Edit')),
                      PopupMenuItem(value: 'delete', child: Text('Delete')),
                    ],
                  )
                : Text(c["instructor"]?.toString() ?? ""),
          ),
        );
      },
    );
  }

  @override
  void dispose() {
    _tabController?.dispose();
    super.dispose();
  }
}
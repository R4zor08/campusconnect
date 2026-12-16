import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../models/schedule.dart';
import '../services/api_service.dart';

class ScheduleFormScreen extends StatefulWidget {
  final int userId;
  final ScheduleEntry? entry;

  const ScheduleFormScreen({
    super.key,
    required this.userId,
    this.entry,
  });

  @override
  State<ScheduleFormScreen> createState() => _ScheduleFormScreenState();
}

class _ScheduleFormScreenState extends State<ScheduleFormScreen> {
  final _formKey = GlobalKey<FormState>();
  static const _days = [
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
    'Sunday',
  ];

  late final _codeCtrl =
      TextEditingController(text: widget.entry?.subjectCode ?? '');
  late final _nameCtrl =
      TextEditingController(text: widget.entry?.subjectName ?? '');
  late final _instructorCtrl =
      TextEditingController(text: widget.entry?.instructor ?? '');
  late final _roomCtrl = TextEditingController(text: widget.entry?.room ?? '');
  late String _day = widget.entry?.day ?? 'Monday';
  late final _startCtrl = TextEditingController(
    text: _shortTime(widget.entry?.timeStart),
  );
  late final _endCtrl =
      TextEditingController(text: _shortTime(widget.entry?.timeEnd));
  late final _unitsCtrl =
      TextEditingController(text: '${widget.entry?.units ?? 3}');
  late final _sectionCtrl =
      TextEditingController(text: widget.entry?.section ?? 'A');
  late final _typeCtrl =
      TextEditingController(text: widget.entry?.type ?? 'Lecture');
  bool _isSaving = false;
  String? _error;

  bool get _isEdit => widget.entry != null;

  static String _shortTime(String? t) {
    if (t == null) return '';
    if (t.length >= 5) return t.substring(0, 5);
    return t;
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _isSaving = true;
      _error = null;
    });

    final entry = ScheduleEntry(
      id: widget.entry?.id ?? 0,
      userId: widget.userId,
      subjectCode: _codeCtrl.text.trim(),
      subjectName: _nameCtrl.text.trim(),
      instructor: _instructorCtrl.text.trim(),
      room: _roomCtrl.text.trim(),
      day: _day,
      timeStart: _startCtrl.text.trim(),
      timeEnd: _endCtrl.text.trim(),
      units: int.tryParse(_unitsCtrl.text.trim()) ?? 3,
      section: _sectionCtrl.text.trim(),
      type: _typeCtrl.text.trim(),
      semester: widget.entry?.semester ?? '1st',
      schoolYear: widget.entry?.schoolYear ?? '2025-2026',
    );

    try {
      if (_isEdit) {
        await ApiService().updateScheduleEntry(
          widget.entry!.id,
          entry.toPayload(includeUserId: false),
        );
      } else {
        await ApiService().createScheduleEntry(entry.toPayload());
      }
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('Schedule entry ${_isEdit ? 'updated' : 'created'}.'),
          backgroundColor: Colors.green,
        ),
      );
      context.pop(true);
    } on DioException catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.response?.data?['message']?.toString() ?? 'Save failed.';
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _isSaving = false);
    }
  }

  @override
  void dispose() {
    _codeCtrl.dispose();
    _nameCtrl.dispose();
    _instructorCtrl.dispose();
    _roomCtrl.dispose();
    _startCtrl.dispose();
    _endCtrl.dispose();
    _unitsCtrl.dispose();
    _sectionCtrl.dispose();
    _typeCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(_isEdit ? 'Edit class' : 'Add class'),
      ),
      body: Form(
        key: _formKey,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ...[
              Card(
                color: Colors.red.shade50,
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Text(_error!, style: const TextStyle(color: Colors.red)),
                ),
              ),
              const SizedBox(height: 12),
            ],
            Text('Student user ID: ${widget.userId}'),
            const SizedBox(height: 12),
            TextFormField(
              controller: _codeCtrl,
              decoration: const InputDecoration(
                labelText: 'Subject code',
                border: OutlineInputBorder(),
              ),
              validator: (v) =>
                  v == null || v.trim().isEmpty ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _nameCtrl,
              decoration: const InputDecoration(
                labelText: 'Subject name',
                border: OutlineInputBorder(),
              ),
              validator: (v) =>
                  v == null || v.trim().isEmpty ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _instructorCtrl,
              decoration: const InputDecoration(
                labelText: 'Instructor',
                border: OutlineInputBorder(),
              ),
              validator: (v) =>
                  v == null || v.trim().isEmpty ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _roomCtrl,
              decoration: const InputDecoration(
                labelText: 'Room',
                border: OutlineInputBorder(),
              ),
              validator: (v) =>
                  v == null || v.trim().isEmpty ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            DropdownButtonFormField<String>(
              // ignore: deprecated_member_use
              value: _day,
              decoration: const InputDecoration(
                labelText: 'Day',
                border: OutlineInputBorder(),
              ),
              items: _days
                  .map((d) => DropdownMenuItem(value: d, child: Text(d)))
                  .toList(),
              onChanged: (v) => setState(() => _day = v ?? 'Monday'),
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                Expanded(
                  child: TextFormField(
                    controller: _startCtrl,
                    decoration: const InputDecoration(
                      labelText: 'Start (HH:MM)',
                      border: OutlineInputBorder(),
                    ),
                    validator: (v) =>
                        v == null || v.trim().isEmpty ? 'Required' : null,
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: TextFormField(
                    controller: _endCtrl,
                    decoration: const InputDecoration(
                      labelText: 'End (HH:MM)',
                      border: OutlineInputBorder(),
                    ),
                    validator: (v) =>
                        v == null || v.trim().isEmpty ? 'Required' : null,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _unitsCtrl,
              keyboardType: TextInputType.number,
              decoration: const InputDecoration(
                labelText: 'Units',
                border: OutlineInputBorder(),
              ),
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _sectionCtrl,
              decoration: const InputDecoration(
                labelText: 'Section',
                border: OutlineInputBorder(),
              ),
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _typeCtrl,
              decoration: const InputDecoration(
                labelText: 'Type',
                border: OutlineInputBorder(),
              ),
            ),
            const SizedBox(height: 24),
            FilledButton(
              onPressed: _isSaving ? null : _submit,
              child: _isSaving
                  ? const SizedBox(
                      width: 22,
                      height: 22,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : Text(_isEdit ? 'Save changes' : 'Create'),
            ),
          ],
        ),
      ),
    );
  }
}
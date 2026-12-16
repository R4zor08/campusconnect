import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../models/schedule.dart';
import '../services/api_service.dart';
import '../utils/schedule_time.dart';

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
    text: ScheduleTime.formatDisplay(widget.entry?.timeStart),
  );
  late final _endCtrl = TextEditingController(
    text: ScheduleTime.formatDisplay(widget.entry?.timeEnd),
  );
  late final _unitsCtrl =
      TextEditingController(text: '${widget.entry?.units ?? 3}');
  late final _sectionCtrl =
      TextEditingController(text: widget.entry?.section ?? 'A');
  late final _typeCtrl =
      TextEditingController(text: widget.entry?.type ?? 'Lecture');

  bool _isSaving = false;
  String? _error;
  final Map<String, String> _fieldErrors = {};

  bool get _isEdit => widget.entry != null;

  Future<void> _pickTime({required bool isStart}) async {
    final current = ScheduleTime.parse(
      isStart ? _startCtrl.text : _endCtrl.text,
    );
    final initial = TimeOfDay(
      hour: current?.hour ?? (isStart ? 7 : 9),
      minute: current?.minute ?? (isStart ? 30 : 0),
    );
    final picked = await showTimePicker(
      context: context,
      initialTime: initial,
      builder: (context, child) {
        return MediaQuery(
          data: MediaQuery.of(context).copyWith(alwaysUse24HourFormat: true),
          child: child ?? const SizedBox.shrink(),
        );
      },
    );
    if (picked == null || !mounted) return;

    final display =
        '${picked.hour.toString().padLeft(2, '0')}:${picked.minute.toString().padLeft(2, '0')}';
    setState(() {
      if (isStart) {
        _startCtrl.text = display;
        _fieldErrors.remove('time_start');
      } else {
        _endCtrl.text = display;
        _fieldErrors.remove('time_end');
      }
      _error = null;
    });
  }

  Future<void> _submit() async {
    setState(() {
      _error = null;
      _fieldErrors.clear();
    });
    if (!_formKey.currentState!.validate()) return;

    setState(() => _isSaving = true);

    final entry = ScheduleEntry(
      id: widget.entry?.id ?? 0,
      userId: widget.userId,
      subjectCode: _codeCtrl.text.trim(),
      subjectName: _nameCtrl.text.trim(),
      instructor: _instructorCtrl.text.trim(),
      room: _roomCtrl.text.trim(),
      day: _day,
      timeStart: ScheduleTime.formatApi(_startCtrl.text),
      timeEnd: ScheduleTime.formatApi(_endCtrl.text),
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
      _applyApiErrors(e);
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _isSaving = false);
    }
  }

  void _applyApiErrors(DioException e) {
    final data = e.response?.data;
    if (data is! Map) {
      setState(() => _error = 'Save failed.');
      return;
    }

    final errors = data['errors'];
    if (errors is Map) {
      final mapped = <String, String>{};
      errors.forEach((key, value) {
        if (value is List && value.isNotEmpty) {
          mapped[key.toString()] = value.first.toString();
        } else if (value != null) {
          mapped[key.toString()] = value.toString();
        }
      });
      if (mapped.isNotEmpty) {
        setState(() {
          _fieldErrors
            ..clear()
            ..addAll(mapped);
          _error = null;
        });
        return;
      }
    }

    setState(() {
      _error = data['message']?.toString() ?? 'Save failed.';
    });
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

  InputDecoration _decoration(String label, {String? fieldKey}) {
    return InputDecoration(
      labelText: label,
      border: const OutlineInputBorder(),
      errorText: fieldKey == null ? null : _fieldErrors[fieldKey],
    );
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
              decoration: _decoration('Subject code', fieldKey: 'subject_code'),
              validator: (v) =>
                  v == null || v.trim().isEmpty ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _nameCtrl,
              decoration: _decoration('Subject name', fieldKey: 'subject_name'),
              validator: (v) =>
                  v == null || v.trim().isEmpty ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _instructorCtrl,
              decoration: _decoration('Instructor', fieldKey: 'instructor'),
              validator: (v) =>
                  v == null || v.trim().isEmpty ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _roomCtrl,
              decoration: _decoration('Room', fieldKey: 'room'),
              validator: (v) =>
                  v == null || v.trim().isEmpty ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            DropdownButtonFormField<String>(
              // ignore: deprecated_member_use
              value: _day,
              decoration: _decoration('Day', fieldKey: 'day'),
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
                    readOnly: true,
                    onTap: () => _pickTime(isStart: true),
                    decoration: _decoration(
                      'Start (HH:mm)',
                      fieldKey: 'time_start',
                    ).copyWith(
                      suffixIcon: IconButton(
                        icon: const Icon(Icons.schedule),
                        onPressed: () => _pickTime(isStart: true),
                      ),
                    ),
                    validator: (v) {
                      if (v == null || v.trim().isEmpty) return 'Required';
                      if (ScheduleTime.parse(v) == null) {
                        return 'Use HH:mm';
                      }
                      return null;
                    },
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: TextFormField(
                    controller: _endCtrl,
                    readOnly: true,
                    onTap: () => _pickTime(isStart: false),
                    decoration: _decoration(
                      'End (HH:mm)',
                      fieldKey: 'time_end',
                    ).copyWith(
                      suffixIcon: IconButton(
                        icon: const Icon(Icons.schedule),
                        onPressed: () => _pickTime(isStart: false),
                      ),
                    ),
                    validator: (v) {
                      if (v == null || v.trim().isEmpty) return 'Required';
                      if (ScheduleTime.parse(v) == null) {
                        return 'Use HH:mm';
                      }
                      if (!ScheduleTime.isEndAfterStart(
                        _startCtrl.text,
                        v,
                      )) {
                        return 'Must be after start';
                      }
                      return null;
                    },
                  ),
                ),
              ],
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _unitsCtrl,
              keyboardType: TextInputType.number,
              decoration: _decoration('Units', fieldKey: 'units'),
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _sectionCtrl,
              decoration: _decoration('Section', fieldKey: 'section'),
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _typeCtrl,
              decoration: _decoration('Type', fieldKey: 'type'),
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

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../models/event.dart';
import '../services/api_service.dart';

class EventFormScreen extends StatefulWidget {
  final Event? event;

  const EventFormScreen({super.key, this.event});

  @override
  State<EventFormScreen> createState() => _EventFormScreenState();
}

class _EventFormScreenState extends State<EventFormScreen> {
  final _formKey = GlobalKey<FormState>();
  late final _titleCtrl = TextEditingController(text: widget.event?.title);
  late final _descCtrl =
      TextEditingController(text: widget.event?.description);
  late final _locationCtrl =
      TextEditingController(text: widget.event?.location);
  late final _dateCtrl = TextEditingController(text: widget.event?.date ?? '');
  late final _timeStartCtrl =
      TextEditingController(text: _shortTime(widget.event?.timeStart));
  late final _timeEndCtrl =
      TextEditingController(text: _shortTime(widget.event?.timeEnd));
  late final _categoryCtrl =
      TextEditingController(text: widget.event?.category ?? 'General');
  late final _capacityCtrl = TextEditingController(
    text: widget.event?.capacity.toString() ?? '100',
  );
  late bool _isFree = widget.event?.isFree ?? true;
  String? _status;
  bool _isSaving = false;
  String? _error;

  bool get _isEdit => widget.event != null;

  static String _shortTime(String? t) {
    if (t == null) return '';
    if (t.length >= 5) return t.substring(0, 5);
    return t;
  }

  static String _apiTime(String hhmm) {
    return hhmm.length == 5 ? '$hhmm:00' : hhmm;
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _isSaving = true;
      _error = null;
    });

    final payload = <String, dynamic>{
      'title': _titleCtrl.text.trim(),
      'description': _descCtrl.text.trim(),
      'location': _locationCtrl.text.trim(),
      'date': _dateCtrl.text.trim(),
      'time_start': _apiTime(_timeStartCtrl.text.trim()),
      'time_end': _apiTime(_timeEndCtrl.text.trim()),
      'category': _categoryCtrl.text.trim(),
      'capacity': int.tryParse(_capacityCtrl.text.trim()) ?? 100,
      'is_free': _isFree,
    };
    if (_status != null) payload['status'] = _status;

    try {
      if (_isEdit) {
        await ApiService().updateEvent(widget.event!.id, payload);
      } else {
        await ApiService().createEvent(payload);
      }
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('Event ${_isEdit ? 'updated' : 'created'}.'),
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
  void initState() {
    super.initState();
    _status = widget.event?.status;
  }

  @override
  void dispose() {
    _titleCtrl.dispose();
    _descCtrl.dispose();
    _locationCtrl.dispose();
    _dateCtrl.dispose();
    _timeStartCtrl.dispose();
    _timeEndCtrl.dispose();
    _categoryCtrl.dispose();
    _capacityCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(_isEdit ? 'Edit event' : 'New event')),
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
            TextFormField(
              controller: _titleCtrl,
              decoration: const InputDecoration(
                labelText: 'Title',
                border: OutlineInputBorder(),
              ),
              validator: (v) =>
                  v == null || v.trim().isEmpty ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _descCtrl,
              minLines: 3,
              maxLines: 6,
              decoration: const InputDecoration(
                labelText: 'Description',
                border: OutlineInputBorder(),
              ),
              validator: (v) =>
                  v == null || v.trim().isEmpty ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _locationCtrl,
              decoration: const InputDecoration(
                labelText: 'Location',
                border: OutlineInputBorder(),
              ),
              validator: (v) =>
                  v == null || v.trim().isEmpty ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _dateCtrl,
              decoration: const InputDecoration(
                labelText: 'Date (YYYY-MM-DD)',
                border: OutlineInputBorder(),
              ),
              validator: (v) =>
                  v == null || v.trim().isEmpty ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                Expanded(
                  child: TextFormField(
                    controller: _timeStartCtrl,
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
                    controller: _timeEndCtrl,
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
              controller: _categoryCtrl,
              decoration: const InputDecoration(
                labelText: 'Category',
                border: OutlineInputBorder(),
              ),
              validator: (v) =>
                  v == null || v.trim().isEmpty ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _capacityCtrl,
              keyboardType: TextInputType.number,
              decoration: const InputDecoration(
                labelText: 'Capacity',
                border: OutlineInputBorder(),
              ),
            ),
            const SizedBox(height: 12),
            SwitchListTile(
              title: const Text('Free event'),
              value: _isFree,
              onChanged: (v) => setState(() => _isFree = v),
            ),
            if (_isEdit)
              DropdownButtonFormField<String>(
                // ignore: deprecated_member_use
                value: _status,
                decoration: const InputDecoration(
                  labelText: 'Status',
                  border: OutlineInputBorder(),
                ),
                items: const [
                  DropdownMenuItem(value: 'upcoming', child: Text('Upcoming')),
                  DropdownMenuItem(value: 'ongoing', child: Text('Ongoing')),
                  DropdownMenuItem(value: 'past', child: Text('Past')),
                  DropdownMenuItem(
                    value: 'cancelled',
                    child: Text('Cancelled'),
                  ),
                ],
                onChanged: (v) => setState(() => _status = v),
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
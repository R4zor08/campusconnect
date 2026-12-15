import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../../core/errors/app_exception.dart';
import '../../domain/entities/student.dart';
import '../providers/student_provider.dart';

class StudentFormScreen extends ConsumerStatefulWidget {
  /// Pass an existing [student] for edit mode; null for create mode.
  final Student? student;
  const StudentFormScreen({super.key, this.student});

  @override
  ConsumerState<StudentFormScreen> createState() => _StudentFormScreenState();
}

class _StudentFormScreenState extends ConsumerState<StudentFormScreen> {
  final _formKey = GlobalKey<FormState>();
  late final _nameCtrl = TextEditingController(text: widget.student?.name);
  late final _emailCtrl = TextEditingController(text: widget.student?.email);
  late final _courseCtrl = TextEditingController(text: widget.student?.course);
  late final _snumCtrl = TextEditingController(text: widget.student?.studentNumber);
  late int _yearLevel = widget.student?.yearLevel ?? 1;
  bool _isSaving = false;
  Map<String, String> _serverErrors = {};

  bool get _isEdit => widget.student != null;

  Future<void> _submit() async {
    setState(() => _serverErrors = {});
    if (!_formKey.currentState!.validate()) return;
    setState(() => _isSaving = true);

    final data = {
      'name': _nameCtrl.text.trim(),
      'email': _emailCtrl.text.trim(),
      'course': _courseCtrl.text.trim(),
      'year_level': _yearLevel,
      'student_number': _snumCtrl.text.trim().isEmpty ? null : _snumCtrl.text.trim(),
    };

    try {
      final notifier = ref.read(studentListProvider.notifier);
      if (_isEdit) {
        await notifier.updateStudent(widget.student!.id, data);
      } else {
        await notifier.createStudent(data);
      }
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text('Student ${_isEdit ? "updated" : "created"} successfully!'),
            backgroundColor: Colors.green,
          ),
        );
        context.pop();
      }
    } on ClientException catch (e) {
      _showError(e.message, validationErrors: e.errors);
    } catch (e) {
      _showError(e.toString());
    } finally {
      if (mounted) setState(() => _isSaving = false);
    }
  }

  void _showError(String msg, {Map<String, dynamic>? validationErrors}) {
    if (!mounted) return;
    if (validationErrors != null) {
      // Show Laravel's 422 messages under the matching fields.
      setState(() {
        _serverErrors = validationErrors.map(
          (k, v) => MapEntry(k, v is List ? v.join(', ') : v.toString()),
        );
      });
    }
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(msg),
        backgroundColor: Colors.red,
        duration: const Duration(seconds: 4),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(_isEdit ? 'Edit Student' : 'New Student'),
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(20),
        child: Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              // Name
              TextFormField(
                controller: _nameCtrl,
                decoration: InputDecoration(
                  labelText: 'Full Name *',
                  prefixIcon: const Icon(Icons.person_outline),
                  border: const OutlineInputBorder(),
                  errorText: _serverErrors['name'],
                ),
                textCapitalization: TextCapitalization.words,
                validator: (v) => (v == null || v.trim().isEmpty) ? 'Name is required.' : null,
              ),
              const SizedBox(height: 16),
              // Email
              TextFormField(
                controller: _emailCtrl,
                decoration: InputDecoration(
                  labelText: 'Email Address *',
                  prefixIcon: const Icon(Icons.email_outlined),
                  border: const OutlineInputBorder(),
                  errorText: _serverErrors['email'],
                ),
                keyboardType: TextInputType.emailAddress,
                validator: (v) {
                  if (v == null || v.trim().isEmpty) return 'Email is required.';
                  if (!RegExp(r'^[\w.+-]+@[\w-]+\.[\w.]+$').hasMatch(v.trim())) {
                    return 'Enter a valid email.';
                  }
                  return null;
                },
              ),
              const SizedBox(height: 16),
              // Course
              TextFormField(
                controller: _courseCtrl,
                decoration: InputDecoration(
                  labelText: 'Course *',
                  prefixIcon: const Icon(Icons.school_outlined),
                  border: const OutlineInputBorder(),
                  errorText: _serverErrors['course'],
                ),
                textCapitalization: TextCapitalization.characters,
                validator: (v) => (v == null || v.trim().isEmpty) ? 'Course is required.' : null,
              ),
              const SizedBox(height: 16),
              // Year Level
              DropdownButtonFormField<int>(
                initialValue: _yearLevel,
                decoration: InputDecoration(
                  labelText: 'Year Level *',
                  prefixIcon: const Icon(Icons.format_list_numbered),
                  border: const OutlineInputBorder(),
                  errorText: _serverErrors['year_level'],
                ),
                items: List.generate(
                  5,
                  (i) => DropdownMenuItem(value: i + 1, child: Text('Year ${i + 1}')),
                ),
                onChanged: (v) => setState(() => _yearLevel = v!),
              ),
              const SizedBox(height: 16),
              // Student Number (optional)
              TextFormField(
                controller: _snumCtrl,
                decoration: InputDecoration(
                  labelText: 'Student Number (optional)',
                  prefixIcon: const Icon(Icons.badge_outlined),
                  border: const OutlineInputBorder(),
                  errorText: _serverErrors['student_number'],
                ),
              ),
              const SizedBox(height: 32),
              // Submit
              FilledButton.icon(
                onPressed: _isSaving ? null : _submit,
                icon: _isSaving
                    ? const SizedBox(
                        width: 18,
                        height: 18,
                        child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                      )
                    : Icon(_isEdit ? Icons.save_outlined : Icons.add),
                label: Text(_isEdit ? 'Save Changes' : 'Create Student'),
                style: FilledButton.styleFrom(
                  padding: const EdgeInsets.symmetric(vertical: 14),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  @override
  void dispose() {
    _nameCtrl.dispose();
    _emailCtrl.dispose();
    _courseCtrl.dispose();
    _snumCtrl.dispose();
    super.dispose();
  }
}

/// Edit route fallback: loads the student from the API when it wasn't
/// passed in or found in the list (e.g. direct navigation).
class StudentEditLoader extends ConsumerWidget {
  final int studentId;
  const StudentEditLoader({super.key, required this.studentId});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final fromList = ref.watch(singleStudentProvider(studentId));
    if (fromList != null) return StudentFormScreen(student: fromList);

    return ref.watch(studentByIdProvider(studentId)).when(
          data: (s) => StudentFormScreen(student: s),
          loading: () => Scaffold(
            appBar: AppBar(title: const Text('Edit Student')),
            body: const Center(child: CircularProgressIndicator()),
          ),
          error: (e, _) => Scaffold(
            appBar: AppBar(title: const Text('Edit Student')),
            body: Center(child: Text('Could not load student: $e')),
          ),
        );
  }
}

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../../core/utils/date_formatter.dart';
import '../../domain/entities/student.dart';
import '../providers/student_provider.dart';

class StudentDetailScreen extends ConsumerWidget {
  final int studentId;
  const StudentDetailScreen({super.key, required this.studentId});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    // Prefer the list state (no extra API call); fall back to GET /students/{id}.
    final fromList = ref.watch(singleStudentProvider(studentId));
    if (fromList != null) return _DetailView(student: fromList);

    return ref.watch(studentByIdProvider(studentId)).when(
          data: (s) => _DetailView(student: s),
          loading: () => Scaffold(
            appBar: AppBar(),
            body: const Center(child: CircularProgressIndicator()),
          ),
          error: (e, _) => Scaffold(
            appBar: AppBar(),
            body: Center(child: Text('Could not load student: $e')),
          ),
        );
  }
}

class _DetailView extends StatelessWidget {
  final Student student;
  const _DetailView({required this.student});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(student.name),
        actions: [
          IconButton(
            tooltip: 'Edit',
            icon: const Icon(Icons.edit_outlined),
            onPressed: () => context.push('/students/${student.id}/edit', extra: student),
          ),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          // Avatar
          Center(
            child: CircleAvatar(
              radius: 48,
              backgroundColor: Theme.of(context).colorScheme.primaryContainer,
              child: Text(
                student.name.isNotEmpty ? student.name[0].toUpperCase() : '?',
                style: TextStyle(
                  fontSize: 40,
                  color: Theme.of(context).colorScheme.onPrimaryContainer,
                  fontWeight: FontWeight.bold,
                ),
              ),
            ),
          ),
          const SizedBox(height: 24),
          _DetailCard(student: student),
        ],
      ),
    );
  }
}

class _DetailCard extends StatelessWidget {
  final Student student;
  const _DetailCard({required this.student});

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            _row(context, Icons.person_outline, 'Full Name', student.name),
            _row(context, Icons.email_outlined, 'Email', student.email),
            _row(context, Icons.school_outlined, 'Course', student.course),
            _row(context, Icons.format_list_numbered, 'Year Level', 'Year ${student.yearLevel}'),
            _row(context, Icons.badge_outlined, 'Student Number', student.studentNumber ?? '—'),
            _row(context, Icons.calendar_today_outlined, 'Enrolled',
                DateFormatter.ymd(student.createdAt)),
          ],
        ),
      ),
    );
  }

  Widget _row(BuildContext ctx, IconData icon, String label, String value) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 10),
        child: Row(
          children: [
            Icon(icon, size: 20, color: Theme.of(ctx).colorScheme.primary),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(label,
                      style: Theme.of(ctx).textTheme.labelSmall?.copyWith(color: Colors.grey)),
                  Text(value, style: Theme.of(ctx).textTheme.bodyLarge),
                ],
              ),
            ),
          ],
        ),
      );
}

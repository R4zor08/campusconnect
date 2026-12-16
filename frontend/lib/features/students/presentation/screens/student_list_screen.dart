import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../../services/auth_service.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/loading_shimmer.dart';
import '../../domain/entities/student.dart';
import '../providers/student_provider.dart';

class StudentListScreen extends ConsumerStatefulWidget {
  const StudentListScreen({super.key});

  @override
  ConsumerState<StudentListScreen> createState() => _StudentListScreenState();
}

class _StudentListScreenState extends ConsumerState<StudentListScreen> {
  final _searchCtrl = TextEditingController();
  final _scrollCtrl = ScrollController();
  Timer? _debounce;
  bool _isStaff = false;

  @override
  void initState() {
    super.initState();
    _scrollCtrl.addListener(_onScroll);
    AuthService().isStaff().then((v) {
      if (mounted) setState(() => _isStaff = v);
    });
  }

  void _onScroll() {
    if (_scrollCtrl.position.pixels >= _scrollCtrl.position.maxScrollExtent - 200) {
      ref.read(studentListProvider.notifier).loadMore();
    }
  }

  /// Loads the next page when the current one doesn't fill the screen,
  /// because no scroll event will fire in that case.
  void _fillViewport() {
    final state = ref.read(studentListProvider);
    if (!mounted || !_scrollCtrl.hasClients) return;
    if (state.hasMore && state.error == null && _scrollCtrl.position.maxScrollExtent <= 0) {
      ref.read(studentListProvider.notifier).loadMore();
    }
  }

  void _onSearch(String value) {
    setState(() {}); // refresh the clear button
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), () {
      ref.read(studentSearchProvider.notifier).state = value.trim();
      ref.read(studentListProvider.notifier).fetchStudents(search: value.trim());
    });
  }

  Future<void> _confirmDelete(BuildContext ctx, Student student) async {
    final confirmed = await showDialog<bool>(
      context: ctx,
      builder: (dialogCtx) => AlertDialog(
        title: const Text('Delete Student'),
        content: Text('Remove ${student.name}? This cannot be undone.'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogCtx, false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: Colors.red),
            onPressed: () => Navigator.pop(dialogCtx, true),
            child: const Text('Delete'),
          ),
        ],
      ),
    );
    if (confirmed != true || !ctx.mounted) return;

    final messenger = ScaffoldMessenger.of(ctx);
    try {
      await ref.read(studentListProvider.notifier).deleteStudent(student.id);
      messenger.showSnackBar(SnackBar(content: Text('${student.name} deleted.')));
    } catch (e) {
      messenger.showSnackBar(
        SnackBar(
          content: Text('Failed to delete student. $e'),
          backgroundColor: Colors.red,
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(studentListProvider);
    final notifier = ref.read(studentListProvider.notifier);
    WidgetsBinding.instance.addPostFrameCallback((_) => _fillViewport());

    return Scaffold(
      appBar: AppBar(
        title: const Text('Students'),
        backgroundColor: Theme.of(context).colorScheme.inversePrimary,
        bottom: PreferredSize(
          preferredSize: const Size.fromHeight(64),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 0, 12, 8),
            child: SearchBar(
              controller: _searchCtrl,
              hintText: 'Search by name, email, course...',
              leading: const Icon(Icons.search),
              onChanged: _onSearch,
              trailing: [
                if (_searchCtrl.text.isNotEmpty)
                  IconButton(
                    icon: const Icon(Icons.clear),
                    onPressed: () {
                      _searchCtrl.clear();
                      _onSearch('');
                    },
                  ),
              ],
            ),
          ),
        ),
      ),
      body: RefreshIndicator(
        onRefresh: () => notifier.fetchStudents(search: _searchCtrl.text.trim()),
        child: Builder(
          builder: (context) {
            if (state.isLoading && state.students.isEmpty) {
              return const LoadingShimmer();
            }
            if (state.error != null && state.students.isEmpty) {
              return EmptyState(
                icon: Icons.cloud_off,
                title: 'Could not load students',
                subtitle: state.error!,
                action: TextButton(
                  onPressed: () => notifier.fetchStudents(),
                  child: const Text('Retry'),
                ),
              );
            }
            if (state.students.isEmpty) {
              return EmptyState(
                icon: Icons.school_outlined,
                title: _searchCtrl.text.isEmpty ? 'No students yet' : 'No matches',
                subtitle: _searchCtrl.text.isEmpty
                    ? 'Tap + to add the first student.'
                    : 'No student matches "${_searchCtrl.text}".',
              );
            }

            final showFooter = state.isLoadingMore || state.error != null;
            return Column(
              children: [
                // Total count banner
                Container(
                  color: Theme.of(context).colorScheme.surfaceContainerHighest,
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
                  alignment: Alignment.centerLeft,
                  child: Row(
                    children: [
                      Text(
                        '${state.total} student${state.total == 1 ? "" : "s"}',
                        style: Theme.of(context).textTheme.labelMedium,
                      ),
                      if (state.isLoading) ...[
                        const SizedBox(width: 8),
                        const SizedBox(
                          width: 12,
                          height: 12,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        ),
                      ],
                    ],
                  ),
                ),
                Expanded(
                  child: ListView.separated(
                    controller: _scrollCtrl,
                    physics: const AlwaysScrollableScrollPhysics(),
                    padding: const EdgeInsets.only(bottom: 88),
                    itemCount: state.students.length + (showFooter ? 1 : 0),
                    separatorBuilder: (_, __) => const Divider(height: 1),
                    itemBuilder: (ctx, i) {
                      if (i == state.students.length) {
                        return _ListFooter(
                          isLoading: state.isLoadingMore,
                          error: state.error,
                          onRetry: notifier.loadMore,
                        );
                      }
                      final s = state.students[i];
                      return ListTile(
                        leading: CircleAvatar(
                          backgroundColor: Theme.of(ctx).colorScheme.primaryContainer,
                          child: Text(
                            s.name.isNotEmpty ? s.name[0].toUpperCase() : '?',
                            style: TextStyle(
                              color: Theme.of(ctx).colorScheme.onPrimaryContainer,
                              fontWeight: FontWeight.bold,
                            ),
                          ),
                        ),
                        title: Text(s.name, style: const TextStyle(fontWeight: FontWeight.w600)),
                        subtitle: Text('${s.course} · Year ${s.yearLevel}'),
                        trailing: _isStaff
                            ? Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  IconButton(
                                    tooltip: 'Edit',
                                    icon: const Icon(Icons.edit_outlined),
                                    onPressed: () => context.push(
                                      '/students/${s.id}/edit',
                                      extra: s,
                                    ),
                                  ),
                                  IconButton(
                                    tooltip: 'Delete',
                                    icon: const Icon(Icons.delete_outline,
                                        color: Colors.red),
                                    onPressed: () => _confirmDelete(ctx, s),
                                  ),
                                ],
                              )
                            : null,
                        onTap: () => context.push('/students/${s.id}'),
                      );
                    },
                  ),
                ),
              ],
            );
          },
        ),
      ),
      floatingActionButton: _isStaff
          ? FloatingActionButton.extended(
              heroTag: 'add-student',
              onPressed: () => context.push('/students/create'),
              icon: const Icon(Icons.add),
              label: const Text('Add Student'),
            )
          : null,
    );
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _searchCtrl.dispose();
    _scrollCtrl.dispose();
    super.dispose();
  }
}

class _ListFooter extends StatelessWidget {
  final bool isLoading;
  final String? error;
  final VoidCallback onRetry;

  const _ListFooter({required this.isLoading, required this.error, required this.onRetry});

  @override
  Widget build(BuildContext context) {
    if (isLoading) {
      return const Padding(
        padding: EdgeInsets.all(16),
        child: Center(child: CircularProgressIndicator()),
      );
    }
    return Padding(
      padding: const EdgeInsets.all(12),
      child: Column(
        children: [
          Text(error ?? '', style: const TextStyle(color: Colors.red), textAlign: TextAlign.center),
          TextButton(onPressed: onRetry, child: const Text('Retry')),
        ],
      ),
    );
  }
}

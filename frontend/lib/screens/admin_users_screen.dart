import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../config.dart';
import '../features/admin/presentation/providers/admin_users_provider.dart';

class AdminUsersScreen extends ConsumerStatefulWidget {
  const AdminUsersScreen({super.key});

  @override
  ConsumerState<AdminUsersScreen> createState() => _AdminUsersScreenState();
}

class _AdminUsersScreenState extends ConsumerState<AdminUsersScreen> {
  final _searchCtrl = TextEditingController();

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _toggleActive(Map<String, dynamic> user) async {
    final email = user['email']?.toString() ?? '';
    if (AppConfig.demoMode && !AppConfig.isSyntheticDemoEmail(email)) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text(
            'Demo Mode: only synthetic @campusconnect.test accounts can be changed.',
          ),
        ),
      );
      return;
    }

    final id = user['id'] as int;
    final name = user['name']?.toString() ?? 'User';
    final active = user['is_active'] == true;
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(active ? 'Deactivate account' : 'Activate account'),
        content: Text(
          active
              ? 'Deactivate $name? They will not be able to log in.'
              : 'Activate $name and allow login?',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text('Cancel'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: Text(active ? 'Deactivate' : 'Activate'),
          ),
        ],
      ),
    );
    if (ok != true || !mounted) return;

    try {
      await ref.read(adminUsersProvider.notifier).updateUser(
            id,
            isActive: !active,
          );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(active ? 'Account deactivated.' : 'Account activated.'),
          backgroundColor: Colors.green,
        ),
      );
    } on DioException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            e.response?.data?['message']?.toString() ?? 'Update failed.',
          ),
        ),
      );
    }
  }

  Future<void> _createFaculty() async {
    final nameCtrl = TextEditingController();
    final emailCtrl = TextEditingController(
      text: AppConfig.demoMode ? 'demo.faculty.new@campusconnect.test' : '',
    );
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Create faculty'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              controller: nameCtrl,
              decoration: const InputDecoration(labelText: 'Name'),
            ),
            TextField(
              controller: emailCtrl,
              decoration: const InputDecoration(
                labelText: AppConfig.demoMode
                    ? 'Email (@campusconnect.test only)'
                    : 'Email',
              ),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text('Cancel'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Create'),
          ),
        ],
      ),
    );
    if (ok != true || !mounted) return;

    final email = emailCtrl.text.trim();
    if (AppConfig.demoMode && !AppConfig.isSyntheticDemoEmail(email)) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text(
            'Demo Mode: faculty email must use @campusconnect.test.',
          ),
        ),
      );
      return;
    }

    try {
      final data = await ref.read(adminUsersProvider.notifier).createFaculty(
            name: nameCtrl.text.trim(),
            email: email,
          );
      if (!mounted) return;
      final temp = data['temporary_password']?.toString() ?? '';
      await showDialog<void>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: const Text('Faculty pending approval'),
          content: Text(
            temp.isEmpty
                ? 'Faculty account created and is inactive until you activate it from this list.'
                : 'Account created pending approval.\n\nTemporary password (share securely):\n$temp',
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(ctx),
              child: const Text('OK'),
            ),
          ],
        ),
      );
    } on DioException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            e.response?.data?['message']?.toString() ?? 'Create failed.',
          ),
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(adminUsersProvider);
    final roleFilter = ref.watch(adminUserRoleFilterProvider);
    final activeFilter = ref.watch(adminUserActiveFilterProvider);

    return Scaffold(
      appBar: AppBar(
        title: const Text(
          AppConfig.demoMode ? 'Manage users (Demo Mode)' : 'Manage users',
        ),
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _createFaculty,
        icon: const Icon(Icons.person_add_alt_1),
        label: const Text('Faculty'),
      ),
      body: Column(
        children: [
          if (AppConfig.demoMode)
            Container(
              width: double.infinity,
              color: const Color(0xFF1565C0).withValues(alpha: 0.08),
              padding: const EdgeInsets.all(12),
              child: const Text(
                'Demo Mode: activate/deactivate and create only @campusconnect.test accounts.',
                style: TextStyle(fontSize: 13),
              ),
            ),
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 12, 12, 0),
            child: TextField(
              controller: _searchCtrl,
              decoration: InputDecoration(
                hintText: 'Search name, email, student ID…',
                prefixIcon: const Icon(Icons.search),
                border: const OutlineInputBorder(),
                suffixIcon: IconButton(
                  icon: const Icon(Icons.clear),
                  onPressed: () {
                    _searchCtrl.clear();
                    ref.read(adminUserSearchProvider.notifier).state = '';
                  },
                ),
              ),
              onSubmitted: (v) =>
                  ref.read(adminUserSearchProvider.notifier).state = v.trim(),
            ),
          ),
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.all(12),
            child: Row(
              children: [
                FilterChip(
                  label: const Text('All roles'),
                  selected: roleFilter == null,
                  onSelected: (_) =>
                      ref.read(adminUserRoleFilterProvider.notifier).state =
                          null,
                ),
                const SizedBox(width: 8),
                ...['student', 'faculty', 'admin'].map(
                  (r) => Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: FilterChip(
                      label: Text(r),
                      selected: roleFilter == r,
                      onSelected: (_) =>
                          ref.read(adminUserRoleFilterProvider.notifier).state =
                              r,
                    ),
                  ),
                ),
                const SizedBox(width: 16),
                FilterChip(
                  label: const Text('All status'),
                  selected: activeFilter == null,
                  onSelected: (_) =>
                      ref.read(adminUserActiveFilterProvider.notifier).state =
                          null,
                ),
                const SizedBox(width: 8),
                FilterChip(
                  label: const Text('Active'),
                  selected: activeFilter == true,
                  onSelected: (_) =>
                      ref.read(adminUserActiveFilterProvider.notifier).state =
                          true,
                ),
                const SizedBox(width: 8),
                FilterChip(
                  label: const Text('Inactive'),
                  selected: activeFilter == false,
                  onSelected: (_) =>
                      ref.read(adminUserActiveFilterProvider.notifier).state =
                          false,
                ),
              ],
            ),
          ),
          Expanded(child: _buildBody(state)),
        ],
      ),
    );
  }

  Widget _buildBody(AdminUsersState state) {
    if (state.isLoading && state.users.isEmpty) {
      return const Center(child: CircularProgressIndicator());
    }

    if (state.error != null && state.users.isEmpty) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(Icons.error_outline, size: 48, color: Colors.redAccent),
              const SizedBox(height: 12),
              Text(state.error!, textAlign: TextAlign.center),
              const SizedBox(height: 16),
              ElevatedButton.icon(
                onPressed: () => ref.read(adminUsersProvider.notifier).fetchUsers(),
                icon: const Icon(Icons.refresh),
                label: const Text('Retry'),
              ),
            ],
          ),
        ),
      );
    }

    if (state.users.isEmpty) {
      return const Center(child: Text('No users match your filters.'));
    }

    return RefreshIndicator(
      onRefresh: () => ref.read(adminUsersProvider.notifier).fetchUsers(),
      child: ListView.builder(
        itemCount: state.users.length,
        itemBuilder: (ctx, i) {
          final u = state.users[i];
          final active = u['is_active'] == true;
          return Card(
            margin: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
            child: ListTile(
              leading: CircleAvatar(
                backgroundColor: active ? Colors.blue.shade100 : Colors.grey.shade300,
                child: Text(
                  (u['name']?.toString() ?? '?').substring(0, 1).toUpperCase(),
                ),
              ),
              title: Text(u['name']?.toString() ?? ''),
              subtitle: Text(
                '${u['email']} · ${u['role']}${active ? '' : ' · inactive'}',
              ),
              trailing: () {
                final email = u['email']?.toString() ?? '';
                final canToggle = !AppConfig.demoMode ||
                    AppConfig.isSyntheticDemoEmail(email);
                if (!canToggle) {
                  return const Tooltip(
                    message: 'Demo Mode: real accounts are read-only',
                    child: Icon(Icons.lock_outline, size: 20),
                  );
                }
                return PopupMenuButton<String>(
                  onSelected: (v) {
                    if (v == 'toggle') _toggleActive(u);
                  },
                  itemBuilder: (_) => [
                    PopupMenuItem(
                      value: 'toggle',
                      child: Text(active ? 'Deactivate' : 'Activate'),
                    ),
                  ],
                );
              }(),
            ),
          );
        },
      ),
    );
  }
}
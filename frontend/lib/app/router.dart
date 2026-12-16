import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../features/students/domain/entities/student.dart';
import '../features/students/presentation/screens/student_detail_screen.dart';
import '../features/students/presentation/screens/student_form_screen.dart';
import '../features/students/presentation/screens/student_list_screen.dart';
import '../models/announcement.dart';
import '../models/event.dart';
import '../models/schedule.dart';
import '../screens/admin_users_screen.dart';
import '../screens/announcement_form_screen.dart';
import '../screens/change_password_screen.dart';
import '../screens/chatbot_screen.dart';
import '../screens/event_form_screen.dart';
import '../screens/home_screen.dart';
import '../screens/login_screen.dart';
import '../screens/profile_screen.dart';
import '../screens/register_screen.dart';
import '../screens/schedule_form_screen.dart';
import '../screens/splash_screen.dart';
import 'navigation.dart';

final routerProvider = Provider<GoRouter>((ref) {
  return GoRouter(
    navigatorKey: navigatorKey,
    initialLocation: '/splash', // Always start on SplashScreen (Module 14)
    routes: [
      GoRoute(path: '/splash', builder: (_, __) => const SplashScreen()),
      GoRoute(path: '/login', builder: (_, __) => const LoginScreen()),
      GoRoute(path: '/register', builder: (_, __) => const RegisterScreen()),
      GoRoute(path: '/home', builder: (_, __) => const HomeScreen()),
      GoRoute(path: '/profile', builder: (_, __) => const ProfileScreen()),
      GoRoute(
        path: '/change-password',
        builder: (_, __) => const ChangePasswordScreen(),
      ),
      GoRoute(path: '/chatbot', builder: (_, __) => const ChatbotScreen()),
      GoRoute(
        path: '/admin/users',
        builder: (_, __) => const AdminUsersScreen(),
      ),
      GoRoute(
        path: '/announcements/create',
        builder: (_, __) => const AnnouncementFormScreen(),
      ),
      GoRoute(
        path: '/announcements/:id/edit',
        builder: (_, state) {
          final extra = state.extra;
          if (extra is Announcement) {
            return AnnouncementFormScreen(announcement: extra);
          }
          return const Scaffold(
            body: Center(child: Text('Announcement not found')),
          );
        },
      ),
      GoRoute(
        path: '/events/create',
        builder: (_, __) => const EventFormScreen(),
      ),
      GoRoute(
        path: '/events/:id/edit',
        builder: (_, state) {
          final extra = state.extra;
          if (extra is Event) return EventFormScreen(event: extra);
          return const Scaffold(body: Center(child: Text('Event not found')));
        },
      ),
      GoRoute(
        path: '/schedules/create',
        builder: (_, state) {
          final extra = state.extra;
          final userId = extra is int ? extra : null;
          if (userId == null) {
            return const Scaffold(
              body: Center(child: Text('Student user ID required')),
            );
          }
          return ScheduleFormScreen(userId: userId);
        },
      ),
      GoRoute(
        path: '/schedules/:id/edit',
        builder: (_, state) {
          final extra = state.extra;
          if (extra is Map<String, dynamic>) {
            final userId = extra['userId'] as int?;
            final entry = extra['entry'] as ScheduleEntry?;
            if (userId != null && entry != null) {
              return ScheduleFormScreen(userId: userId, entry: entry);
            }
          }
          return const Scaffold(
            body: Center(child: Text('Schedule entry not found')),
          );
        },
      ),

      // ── Students CRUD (Module 15) ──
      GoRoute(
        path: '/students',
        builder: (_, __) => const StudentListScreen(),
        routes: [
          GoRoute(
            path: 'create',
            builder: (_, __) => const StudentFormScreen(),
          ),
          GoRoute(
            path: ':id',
            builder: (ctx, state) =>
                StudentDetailScreen(studentId: _idFrom(state)),
            routes: [
              GoRoute(
                path: 'edit',
                builder: (ctx, state) {
                  final extra = state.extra;
                  if (extra is Student) return StudentFormScreen(student: extra);
                  return StudentEditLoader(studentId: _idFrom(state));
                },
              ),
            ],
          ),
        ],
      ),
    ],
    errorBuilder: (_, state) => Scaffold(
      appBar: AppBar(),
      body: Center(child: Text('Page not found: ${state.uri}')),
    ),
  );
});

int _idFrom(GoRouterState state) => int.tryParse(state.pathParameters['id'] ?? '') ?? -1;

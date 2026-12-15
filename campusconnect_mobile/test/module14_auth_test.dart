import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:campusconnect_mobile/main.dart';
import 'package:campusconnect_mobile/screens/splash_screen.dart';
import 'package:campusconnect_mobile/screens/login_screen.dart';
import 'package:campusconnect_mobile/screens/register_screen.dart';
import 'package:campusconnect_mobile/screens/profile_screen.dart';
import 'package:campusconnect_mobile/services/auth_service.dart';

void main() {
  setUp(() {
    SharedPreferences.setMockInitialValues({});
  });

  group('Module 14 — AuthService Tests', () {
    test('Singleton instance returns same object', () {
      final a1 = AuthService();
      final a2 = AuthService();
      expect(identical(a1, a2), isTrue);
    });

    test('getCachedUser returns null when no user cached', () async {
      SharedPreferences.setMockInitialValues({});
      final user = await AuthService().getCachedUser();
      expect(user, isNull);
    });

    test('getCachedUser returns cached map when user_data exists', () async {
      final sampleUser = {
        'id': 1,
        'name': 'Juan dela Cruz',
        'email': 'student@university.edu',
        'student_id': '2024-0001',
        'role': 'student',
      };
      SharedPreferences.setMockInitialValues({
        'user_data': jsonEncode(sampleUser),
        'auth_token': 'test_token_123',
      });

      final user = await AuthService().getCachedUser();
      expect(user, isNotNull);
      expect(user!['name'], 'Juan dela Cruz');
      expect(user['role'], 'student');
    });

    test('clearAuthData removes auth_token and user_data', () async {
      SharedPreferences.setMockInitialValues({
        'user_data': '{"name":"Alex"}',
        'auth_token': 'token123',
      });
      await AuthService().clearAuthData();
      final prefs = await SharedPreferences.getInstance();
      expect(prefs.getString('auth_token'), isNull);
      expect(prefs.getString('user_data'), isNull);
    });
  });

  group('Module 14 — SplashScreen Widget Tests', () {
    testWidgets('SplashScreen displays branding and progress indicator',
        (tester) async {
      SharedPreferences.setMockInitialValues({});
      await tester.pumpWidget(
        MaterialApp.router(
          routerConfig: GoRouter(
            initialLocation: '/splash',
            routes: [
              GoRoute(path: '/splash', builder: (_, __) => const SplashScreen()),
              GoRoute(
                path: '/login',
                builder: (_, __) => const Scaffold(body: Text('Login Route')),
              ),
              GoRoute(
                path: '/home',
                builder: (_, __) => const Scaffold(body: Text('Home Route')),
              ),
            ],
          ),
        ),
      );

      expect(find.text('CampusConnect'), findsOneWidget);
      expect(find.byIcon(Icons.school), findsOneWidget);
      expect(find.byType(CircularProgressIndicator), findsOneWidget);

      // No token → SplashScreen redirects to /login
      await tester.pumpAndSettle();
      expect(find.text('Login Route'), findsOneWidget);
    });
  });

  group('Module 14 — LoginScreen Widget & Form Validation Tests', () {
    testWidgets('LoginScreen shows form fields and buttons', (tester) async {
      await tester.pumpWidget(
        MaterialApp(
          routes: {
            '/register': (ctx) => const Scaffold(body: Text('Register Route')),
            '/home': (ctx) => const Scaffold(body: Text('Home Route')),
          },
          home: const LoginScreen(),
        ),
      );

      expect(find.text('CampusConnect'), findsOneWidget);
      expect(find.text('Sign in to your account'), findsOneWidget);
      expect(find.widgetWithText(ElevatedButton, 'Log In'), findsOneWidget);
      expect(find.text('No account yet? '), findsOneWidget);
      expect(find.text('Register'), findsOneWidget);
    });

    testWidgets('Client validation requires email and password',
        (tester) async {
      await tester.pumpWidget(
        const MaterialApp(
          home: LoginScreen(),
        ),
      );

      // Tap Log In with empty fields
      await tester.tap(find.widgetWithText(ElevatedButton, 'Log In'));
      await tester.pumpAndSettle();

      expect(find.text('Email is required'), findsOneWidget);
      expect(find.text('Password is required'), findsOneWidget);
    });

    testWidgets('Client validation rejects invalid email format',
        (tester) async {
      await tester.pumpWidget(
        const MaterialApp(
          home: LoginScreen(),
        ),
      );

      final textFields = find.byType(TextFormField);
      await tester.enterText(textFields.at(0), 'invalidemail');
      await tester.enterText(textFields.at(1), 'password123');

      await tester.tap(find.widgetWithText(ElevatedButton, 'Log In'));
      await tester.pumpAndSettle();

      expect(find.text('Enter a valid email address'), findsOneWidget);
    });

    testWidgets('Password visibility toggle toggles obscureText',
        (tester) async {
      await tester.pumpWidget(
        const MaterialApp(
          home: LoginScreen(),
        ),
      );

      final obscureFinder = find.byWidgetPredicate(
        (widget) => widget is TextField && widget.obscureText == true,
      );
      expect(obscureFinder, findsOneWidget);

      // Tap toggle visibility icon
      await tester.tap(find.byIcon(Icons.visibility_outlined));
      await tester.pumpAndSettle();

      final nonObscureFinder = find.byWidgetPredicate(
        (widget) => widget is TextField && widget.obscureText == false,
      );
      expect(nonObscureFinder, findsNWidgets(2)); // email and now password
    });
  });

  group('Module 14 — RegisterScreen Widget & Form Validation Tests', () {
    testWidgets('RegisterScreen shows all 5 fields', (tester) async {
      await tester.pumpWidget(
        const MaterialApp(
          home: RegisterScreen(),
        ),
      );

      expect(find.text('Create Account'), findsWidgets);
      expect(find.text('Name'), findsOneWidget);
      expect(find.text('Email'), findsOneWidget);
      expect(find.text('Password'), findsOneWidget);
      expect(find.text('Confirm Password'), findsOneWidget);
      expect(find.text('Student ID (optional)'), findsOneWidget);
    });

    testWidgets('Client validation checks required fields and matching password',
        (tester) async {
      await tester.pumpWidget(
        const MaterialApp(
          home: RegisterScreen(),
        ),
      );

      // Tap Create Account with empty fields
      await tester.tap(find.widgetWithText(ElevatedButton, 'Create Account'));
      await tester.pumpAndSettle();

      expect(find.text('Name is required'), findsOneWidget);
      expect(find.text('Email is required'), findsOneWidget);
      expect(find.text('Password is required'), findsOneWidget);

      // Short password & mismatch
      final fields = find.byType(TextFormField);
      await tester.enterText(fields.at(0), 'Alex');
      await tester.enterText(fields.at(1), 'alex@university.edu');
      await tester.enterText(fields.at(2), '12345');
      await tester.enterText(fields.at(3), 'different');

      await tester.tap(find.widgetWithText(ElevatedButton, 'Create Account'));
      await tester.pumpAndSettle();

      expect(find.text('Minimum 8 characters'), findsOneWidget);
      expect(find.text('Passwords do not match'), findsOneWidget);
    });
  });

  group('Module 14 — ProfileScreen Widget Tests', () {
    testWidgets('ProfileScreen displays cached user data and handles edit/cancel',
        (tester) async {
      final sampleUser = {
        'id': 1,
        'name': 'Alex Johnson',
        'email': 'alex@university.edu',
        'student_id': '2025-001',
        'role': 'student',
      };
      SharedPreferences.setMockInitialValues({
        'user_data': jsonEncode(sampleUser),
        'auth_token': 'test_token',
      });

      await tester.pumpWidget(
        const MaterialApp(
          home: ProfileScreen(),
        ),
      );
      await tester.pumpAndSettle();

      expect(find.text('My Profile'), findsOneWidget);
      expect(find.text('A'), findsOneWidget); // Avatar initial
      expect(find.text('Alex Johnson'), findsOneWidget);
      expect(find.text('alex@university.edu'), findsOneWidget);
      expect(find.text('student'), findsOneWidget);
      expect(find.text('Sign Out'), findsOneWidget);

      // Tap edit
      await tester.tap(find.byIcon(Icons.edit));
      await tester.pumpAndSettle();

      expect(find.text('Save'), findsOneWidget);
      expect(find.text('Cancel'), findsOneWidget);

      // Tap cancel
      await tester.tap(find.text('Cancel'));
      await tester.pumpAndSettle();

      expect(find.byIcon(Icons.edit), findsOneWidget);
    });

    testWidgets('ProfileScreen logout button displays confirmation dialog',
        (tester) async {
      final sampleUser = {
        'id': 1,
        'name': 'Alex Johnson',
        'email': 'alex@university.edu',
        'student_id': '2025-001',
        'role': 'student',
      };
      SharedPreferences.setMockInitialValues({
        'user_data': jsonEncode(sampleUser),
        'auth_token': 'test_token',
      });

      await tester.pumpWidget(
        const MaterialApp(
          home: ProfileScreen(),
        ),
      );
      await tester.pumpAndSettle();

      // Tap Sign Out
      await tester.tap(find.text('Sign Out'));
      await tester.pumpAndSettle();

      // Dialog should appear
      expect(find.text('Log Out'), findsWidgets);
      expect(find.text('Are you sure you want to sign out?'), findsOneWidget);
      expect(find.text('Cancel'), findsOneWidget);

      // Tap Cancel in dialog
      await tester.tap(find.text('Cancel'));
      await tester.pumpAndSettle();

      // Dialog closed
      expect(find.text('Are you sure you want to sign out?'), findsNothing);
    });
  });

  group('Module 14 — Main Navigation & Routing Test', () {
    testWidgets('CampusConnectApp initializes with /splash route',
        (tester) async {
      SharedPreferences.setMockInitialValues({});
      await tester.pumpWidget(const ProviderScope(child: CampusConnectApp()));

      // Should show SplashScreen branding
      expect(find.text('CampusConnect'), findsOneWidget);
      expect(find.byIcon(Icons.school), findsOneWidget);
    });
  });
}

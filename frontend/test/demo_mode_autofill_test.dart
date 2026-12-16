import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:campusconnect_mobile/screens/login_screen.dart';

/// Run with:
/// flutter test test/demo_mode_autofill_test.dart \
///   --dart-define=DEMO_MODE=true \
///   --dart-define=DEMO_STUDENT_EMAIL=demo.student@campusconnect.test \
///   --dart-define=DEMO_STUDENT_PASSWORD=DemoStudent!2026 \
///   --dart-define=DEMO_FACULTY_EMAIL=demo.faculty@campusconnect.test \
///   --dart-define=DEMO_FACULTY_PASSWORD=DemoFaculty!2026 \
///   --dart-define=DEMO_ADMIN_EMAIL=demo.admin@campusconnect.test \
///   --dart-define=DEMO_ADMIN_PASSWORD=DemoAdmin!2026
void main() {
  const demoMode = bool.fromEnvironment('DEMO_MODE');

  testWidgets(
    'Demo role chips fill synthetic dart-define credentials only',
    (tester) async {
      await tester.pumpWidget(const MaterialApp(home: LoginScreen()));
      await tester.pumpAndSettle();

      expect(find.text('Demo Student'), findsOneWidget);
      expect(find.text('Demo Faculty'), findsOneWidget);
      expect(find.text('Demo Admin'), findsOneWidget);

      await tester.tap(find.text('Demo Student'));
      await tester.pumpAndSettle();
      expect(find.text('demo.student@campusconnect.test'), findsOneWidget);

      await tester.tap(find.text('Demo Faculty'));
      await tester.pumpAndSettle();
      expect(find.text('demo.faculty@campusconnect.test'), findsOneWidget);

      await tester.tap(find.text('Demo Admin'));
      await tester.pumpAndSettle();
      expect(find.text('demo.admin@campusconnect.test'), findsOneWidget);

      // Never hardcode university production emails into the UI.
      expect(find.text('admin@university.edu'), findsNothing);
      expect(find.text('msantos@university.edu'), findsNothing);
    },
    skip: !demoMode,
  );

  testWidgets(
    'Production login chips do not autofill when DEMO_MODE is false',
    (tester) async {
      await tester.pumpWidget(const MaterialApp(home: LoginScreen()));
      await tester.pumpAndSettle();

      expect(find.text('Student'), findsOneWidget);
      expect(find.text('Demo Student'), findsNothing);

      await tester.tap(find.text('Student'));
      await tester.pumpAndSettle();
      expect(find.text('demo.student@campusconnect.test'), findsNothing);
      expect(find.text('admin@university.edu'), findsNothing);
    },
    skip: demoMode,
  );
}

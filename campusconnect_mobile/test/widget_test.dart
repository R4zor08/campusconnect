import 'package:flutter_test/flutter_test.dart';
import 'package:campusconnect_mobile/models/announcement.dart';

void main() {
  test('Announcement model test', () {
    const a = Announcement(
      id: 1,
      title: 'Test',
      body: 'Body',
      category: 'Academic',
      priority: 'high',
      isPinned: true,
      createdAt: '2025-08-01 10:00:00',
    );
    expect(a.title, 'Test');
    expect(a.isPinned, true);
  });
}

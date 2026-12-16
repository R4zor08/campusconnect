import 'package:campusconnect_mobile/utils/schedule_time.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('ScheduleTime', () {
    test('parses H:mm, HH:mm, and HH:mm:ss', () {
      expect(ScheduleTime.parse('7:30')?.hour, 7);
      expect(ScheduleTime.parse('7:30')?.minute, 30);
      expect(ScheduleTime.parse('07:30')?.hour, 7);
      expect(ScheduleTime.parse('07:30:00')?.minute, 30);
      expect(ScheduleTime.parse('bad'), isNull);
    });

    test('zero-pads display and API formats', () {
      expect(ScheduleTime.formatDisplay('7:30'), '07:30');
      expect(ScheduleTime.formatDisplay('09:00:00'), '09:00');
      expect(ScheduleTime.formatApi('7:30'), '07:30:00');
      expect(ScheduleTime.formatApi('9:00'), '09:00:00');
      expect(ScheduleTime.formatApi('09:15:00'), '09:15:00');
    });

    test('end must be after start', () {
      expect(ScheduleTime.isEndAfterStart('07:30', '09:00'), isTrue);
      expect(ScheduleTime.isEndAfterStart('09:00', '09:00'), isFalse);
      expect(ScheduleTime.isEndAfterStart('10:00', '09:00'), isFalse);
    });
  });
}

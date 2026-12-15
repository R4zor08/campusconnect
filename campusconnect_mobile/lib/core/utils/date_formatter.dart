import 'package:intl/intl.dart';

class DateFormatter {
  DateFormatter._();

  /// e.g. 2025-01-10
  static String ymd(DateTime date) => DateFormat('yyyy-MM-dd').format(date.toLocal());

  /// e.g. Jan 10, 2025
  static String readable(DateTime date) => DateFormat.yMMMd().format(date.toLocal());
}

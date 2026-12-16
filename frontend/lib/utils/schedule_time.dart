/// Shared schedule time helpers: display `HH:mm`, API `HH:mm:ss`.
class ScheduleTime {
  ScheduleTime._();

  /// Parse `H:mm`, `HH:mm`, or `HH:mm:ss` into hours/minutes. Returns null if invalid.
  static ({int hour, int minute})? parse(String? raw) {
    if (raw == null) return null;
    final t = raw.trim();
    if (t.isEmpty) return null;

    final parts = t.split(':');
    if (parts.length < 2 || parts.length > 3) return null;

    final hour = int.tryParse(parts[0]);
    final minute = int.tryParse(parts[1]);
    if (hour == null || minute == null) return null;
    if (hour < 0 || hour > 23 || minute < 0 || minute > 59) return null;

    if (parts.length == 3) {
      final second = int.tryParse(parts[2]);
      if (second == null || second < 0 || second > 59) return null;
    }

    return (hour: hour, minute: minute);
  }

  /// Zero-padded display value `HH:mm`.
  static String formatDisplay(String? raw) {
    final p = parse(raw);
    if (p == null) return '';
    final h = p.hour.toString().padLeft(2, '0');
    final m = p.minute.toString().padLeft(2, '0');
    return '$h:$m';
  }

  /// API value `HH:mm:ss` (seconds always `:00`).
  static String formatApi(String? raw) {
    final display = formatDisplay(raw);
    if (display.isEmpty) return '';
    return '$display:00';
  }

  static bool isEndAfterStart(String? startRaw, String? endRaw) {
    final start = parse(startRaw);
    final end = parse(endRaw);
    if (start == null || end == null) return false;
    final startMin = start.hour * 60 + start.minute;
    final endMin = end.hour * 60 + end.minute;
    return endMin > startMin;
  }
}

import "package:flutter/material.dart";
import "../models/event.dart";

class EventCard extends StatelessWidget {
  final Event event;
  final bool inProgress;
  final bool hasRsvped;
  final VoidCallback? onRsvp;
  final VoidCallback? onCancelRsvp;
  final VoidCallback? onEdit;
  final VoidCallback? onDelete;

  const EventCard({
    super.key,
    required this.event,
    this.inProgress = false,
    this.hasRsvped = false,
    this.onRsvp,
    this.onCancelRsvp,
    this.onEdit,
    this.onDelete,
  });

  @override
  Widget build(BuildContext context) {
    final e = event;
    final rsvped = hasRsvped || e.hasRsvped;

    return Card(
      margin: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    e.title,
                    style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                  ),
                ),
                if (onEdit != null || onDelete != null)
                  PopupMenuButton<String>(
                    onSelected: (v) {
                      if (v == 'edit') onEdit?.call();
                      if (v == 'delete') onDelete?.call();
                    },
                    itemBuilder: (_) => [
                      if (onEdit != null)
                        const PopupMenuItem(value: 'edit', child: Text('Edit')),
                      if (onDelete != null)
                        const PopupMenuItem(
                          value: 'delete',
                          child: Text('Delete'),
                        ),
                    ],
                  ),
              ],
            ),
            const SizedBox(height: 4),
            Text(
              e.description,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(color: Colors.grey),
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                const Icon(Icons.calendar_today, size: 14, color: Colors.grey),
                const SizedBox(width: 4),
                Text(_formatEventDate(e.date), style: const TextStyle(fontSize: 12)),
                const SizedBox(width: 12),
                const Icon(Icons.location_on, size: 14, color: Colors.grey),
                const SizedBox(width: 4),
                Expanded(
                  child: Text(
                    e.location,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(fontSize: 12),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                Text(
                  "${e.rsvpCount}/${e.capacity} RSVPs",
                  style: const TextStyle(fontWeight: FontWeight.w500),
                ),
                const Spacer(),
                if (rsvped && onCancelRsvp != null)
                  OutlinedButton(
                    onPressed: inProgress ? null : onCancelRsvp,
                    child: inProgress
                        ? const SizedBox(
                            width: 16,
                            height: 16,
                            child: CircularProgressIndicator(strokeWidth: 2),
                          )
                        : const Text("Cancel RSVP"),
                  )
                else if (e.isFull)
                  const Chip(
                    label: Text("Full", style: TextStyle(color: Colors.white, fontSize: 12)),
                    backgroundColor: Colors.redAccent,
                  )
                else
                  ElevatedButton(
                    onPressed: inProgress ? null : onRsvp,
                    child: inProgress
                        ? const SizedBox(
                            width: 16,
                            height: 16,
                            child: CircularProgressIndicator(strokeWidth: 2),
                          )
                        : const Text("RSVP"),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

String _formatEventDate(String raw) {
  final parsed = DateTime.tryParse(raw);
  if (parsed == null) {
    // Already a short date like YYYY-MM-DD
    return raw.length >= 10 ? raw.substring(0, 10) : raw;
  }
  final local = parsed.toLocal();
  final y = local.year.toString().padLeft(4, '0');
  final m = local.month.toString().padLeft(2, '0');
  final d = local.day.toString().padLeft(2, '0');
  return '$y-$m-$d';
}
import "package:flutter/material.dart";
import "../models/event.dart";

class EventCard extends StatelessWidget {
  final Event event;
  final bool inProgress;
  final VoidCallback? onRsvp;

  const EventCard({
    super.key,
    required this.event,
    this.inProgress = false,
    this.onRsvp,
  });

  @override
  Widget build(BuildContext context) {
    final e = event;

    return Card(
      margin: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              e.title,
              style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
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
                Text(e.date, style: const TextStyle(fontSize: 12)),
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
                if (e.isFull)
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

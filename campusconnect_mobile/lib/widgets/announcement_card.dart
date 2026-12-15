import "package:flutter/material.dart";
import "../models/announcement.dart";

class AnnouncementCard extends StatelessWidget {
  final Announcement announcement;
  final VoidCallback? onTap;

  const AnnouncementCard({
    super.key,
    required this.announcement,
    this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    final a = announcement;
    final isHighPriority = a.priority.toLowerCase() == "high";
    final dateStr = a.createdAt.length >= 10 ? a.createdAt.substring(0, 10) : a.createdAt;

    return Card(
      elevation: a.isPinned ? 3 : 1,
      margin: const EdgeInsets.symmetric(vertical: 4),
      child: ListTile(
        onTap: onTap,
        leading: CircleAvatar(
          backgroundColor: isHighPriority ? Colors.red.shade100 : Colors.blue.shade100,
          child: Icon(
            a.isPinned ? Icons.push_pin : Icons.announcement,
            color: isHighPriority ? Colors.red : Colors.blue,
          ),
        ),
        title: Text(
          a.title,
          style: const TextStyle(fontWeight: FontWeight.bold),
        ),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const SizedBox(height: 2),
            Text(
              a.body,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
            ),
            const SizedBox(height: 6),
            Row(
              children: [
                Chip(
                  label: Text(a.category, style: const TextStyle(fontSize: 11)),
                  padding: EdgeInsets.zero,
                  materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                ),
                if (a.isPinned) ...[
                  const SizedBox(width: 6),
                  const Chip(
                    label: Text("Pinned", style: TextStyle(fontSize: 11, color: Colors.white)),
                    backgroundColor: Colors.blueAccent,
                    padding: EdgeInsets.zero,
                    materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  ),
                ],
              ],
            ),
          ],
        ),
        trailing: Text(
          dateStr,
          style: const TextStyle(fontSize: 11, color: Colors.grey),
        ),
      ),
    );
  }
}

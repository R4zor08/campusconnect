<?php

namespace Database\Seeders;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\Seeder;

class NotificationSeeder extends Seeder
{
    public function run(): void
    {
        $student = User::where('email', 'student@university.edu')->first();
        $admin = User::where('email', 'admin@university.edu')->first();
        $faculty = User::where('email', 'msantos@university.edu')->first();

        // 1. Student notifications
        if ($student) {
            $studentNotifications = [
                ['Enrollment Reminder', 'Your enrollment deadline is August 30. Complete enrollment immediately to avoid being dropped.', 'warning', 'school', false, '/enrollment', null],
                ['Event Reminder: IT Summit 2025', 'IT Summit you RSVPed for is tomorrow. Location: IT Auditorium. Bring student ID.', 'info', 'event', false, '/events/2', null],
                ['Grade Released: Mobile Computing', 'Your IT321 midterm grade has been released. Check the student portal.', 'info', 'grade', false, '/grades', null],
                ['Scholarship Application Open', 'OSS accepts scholarship applications until September 15. Submit requirements to OSS Building B.', 'info', 'star', false, '/announcements/4', null],
                ['New Announcement: Foundation Week', 'Foundation Week Activities have been announced. Tap to read.', 'info', 'announcement', false, '/announcements/3', null],
            ];

            foreach ($studentNotifications as [$title, $msg, $type, $icon, $read, $url, $readAt]) {
                Notification::firstOrCreate(
                    ['user_id' => $student->id, 'title' => $title],
                    [
                        'message' => $msg,
                        'type' => $type,
                        'icon' => $icon,
                        'is_read' => $read,
                        'action_url' => $url,
                        'read_at' => $readAt,
                    ]
                );
            }
        }

        // 2. Admin notifications
        if ($admin) {
            $adminNotifications = [
                ['System Backup Completed', 'The weekly automated campus database backup finished successfully.', 'info', 'server', false, '/admin/system', null],
                ['New Faculty Registration', 'Prof. Carlos Mendoza completed onboarding and account verification.', 'info', 'person', false, '/admin/users', null],
                ['Pending Event Approvals', '3 student organization events require administrator review and approval.', 'warning', 'event', false, '/admin/events', null],
            ];

            foreach ($adminNotifications as [$title, $msg, $type, $icon, $read, $url, $readAt]) {
                Notification::firstOrCreate(
                    ['user_id' => $admin->id, 'title' => $title],
                    [
                        'message' => $msg,
                        'type' => $type,
                        'icon' => $icon,
                        'is_read' => $read,
                        'action_url' => $url,
                        'read_at' => $readAt,
                    ]
                );
            }
        }

        // 3. Faculty notifications
        if ($faculty) {
            $facultyNotifications = [
                ['Grade Submission Deadline', 'Final grades for 1st Semester 2025-2026 are due next Monday at 5:00 PM.', 'warning', 'schedule', false, '/faculty/grades', null],
                ['Faculty Assembly Notice', 'Monthly academic council meeting scheduled for Thursday in Conference Room B.', 'info', 'meeting', false, '/faculty/notices', null],
            ];

            foreach ($facultyNotifications as [$title, $msg, $type, $icon, $read, $url, $readAt]) {
                Notification::firstOrCreate(
                    ['user_id' => $faculty->id, 'title' => $title],
                    [
                        'message' => $msg,
                        'type' => $type,
                        'icon' => $icon,
                        'is_read' => $read,
                        'action_url' => $url,
                        'read_at' => $readAt,
                    ]
                );
            }
        }

        $this->command?->info('✅ Notifications seeded for Student, Admin, and Faculty.');
    }
}

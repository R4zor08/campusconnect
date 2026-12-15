<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\ChatbotMessage;
use App\Models\Event;
use App\Models\EventRsvp;
use App\Models\Notification;
use App\Models\Schedule;
use App\Models\User;
use Tests\TestCase;

class Module12CheckpointsTest extends TestCase
{

    private User $student;
    private User $faculty;
    private User $admin;
    private string $studentToken;
    private string $facultyToken;
    private string $adminToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::firstOrCreate(
            ['email' => 'admin@university.edu'],
            [
                'name' => 'System Administrator',
                'password' => bcrypt('admin@2025'),
                'role' => 'admin',
                'email_verified_at' => now(),
            ]
        );

        $this->faculty = User::firstOrCreate(
            ['email' => 'msantos@university.edu'],
            [
                'name' => 'Prof. Maria Santos',
                'password' => bcrypt('faculty@2025'),
                'role' => 'faculty',
                'email_verified_at' => now(),
            ]
        );

        $this->student = User::firstOrCreate(
            ['email' => 'student@university.edu'],
            [
                'name' => 'Juan dela Cruz',
                'password' => bcrypt('password123'),
                'role' => 'student',
                'student_id' => '2021-00123',
                'email_verified_at' => now(),
            ]
        );

        $this->studentToken = $this->student->createToken('test-student')->plainTextToken;
        $this->facultyToken = $this->faculty->createToken('test-faculty')->plainTextToken;
        $this->adminToken = $this->admin->createToken('test-admin')->plainTextToken;

        // Isolated sqlite tests start empty — seed minimum fixtures (do not rely on live MySQL data).
        Announcement::create([
            'user_id' => $this->admin->id,
            'title' => 'Welcome Week Orientation',
            'body' => 'Join us for the campus orientation program.',
            'category' => 'Academic',
            'priority' => 'high',
            'is_pinned' => true,
        ]);

        Event::create([
            'user_id' => $this->faculty->id,
            'title' => 'Career Fair 2025',
            'description' => 'Meet recruiters from top companies.',
            'location' => 'Main Gymnasium',
            'date' => now()->addDays(14)->toDateString(),
            'time_start' => '09:00:00',
            'time_end' => '16:00:00',
            'category' => 'Career',
            'status' => 'upcoming',
            'capacity' => 100,
            'is_free' => true,
            'registration_deadline' => now()->addDays(10)->toDateString(),
        ]);

        foreach (['Monday', 'Wednesday', 'Friday'] as $i => $day) {
            Schedule::create([
                'user_id' => $this->student->id,
                'subject_code' => 'CS10' . ($i + 1),
                'subject_name' => 'Course ' . ($i + 1),
                'units' => 3,
                'day' => $day,
                'time_start' => sprintf('%02d:00:00', 8 + $i),
                'time_end' => sprintf('%02d:00:00', 9 + $i),
                'room' => 'A' . (100 + $i),
                'instructor' => 'Prof. Santos',
                'school_year' => '2025-2026',
                'semester' => '1st',
            ]);
        }
    }

    // ── PART A — Announcement Controller — All 9 Tests & Checkpoint A ──

    public function test_part_a_announcements_full_flow(): void
    {
        // 1. GET /announcements (student) -> 200 + seeded announcements with user object
        app('auth')->forgetGuards();
        $res1 = $this->withToken($this->studentToken)->getJson('/api/v1/announcements');
        $res1->assertStatus(200)
            ->assertJsonPath('success', true);
        $this->assertNotEmpty($res1->json('data'));
        $first = $res1->json('data.0');
        $this->assertArrayHasKey('user', $first);
        $this->assertArrayHasKey('id', $first['user']);
        $this->assertArrayHasKey('name', $first['user']);
        $this->assertArrayHasKey('role', $first['user']);

        // 2. GET /announcements?category=Academic (student) -> 200 + filtered list
        $res2 = $this->withToken($this->studentToken)->getJson('/api/v1/announcements?category=Academic');
        $res2->assertStatus(200);
        foreach ($res2->json('data') as $a) {
            $this->assertEquals('academic', strtolower($a['category']));
        }

        // 3. GET /announcements?pinned=true (student) -> 200 + only pinned
        $res3 = $this->withToken($this->studentToken)->getJson('/api/v1/announcements?pinned=true');
        $res3->assertStatus(200);
        foreach ($res3->json('data') as $a) {
            $this->assertTrue((bool) $a['is_pinned']);
        }

        // 4. POST /announcements (student) -> 403 Forbidden (EnsureIsAdmin blocks student)
        $res4 = $this->withToken($this->studentToken)->postJson('/api/v1/announcements', [
            'title' => 'Student Post Attempt',
            'body' => 'Should be blocked.',
            'category' => 'Academic',
        ]);
        $res4->assertStatus(403);

        // 5. POST /announcements (admin) -> 201 Created
        app('auth')->forgetGuards();
        $res5 = $this->withToken($this->adminToken)->postJson('/api/v1/announcements', [
            'title' => 'Module 12 Test Announcement',
            'body' => 'Created during activity.',
            'category' => 'Academic',
            'priority' => 'medium',
            'is_pinned' => false,
        ]);
        $res5->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.title', 'Module 12 Test Announcement')
            ->assertJsonPath('data.user.role', 'admin');
        $createdId = $res5->json('data.id');
        $this->assertNotNull($createdId);

        // 6. GET /announcements/{id} (student) -> 200 new announcement data
        app('auth')->forgetGuards();
        $res6 = $this->withToken($this->studentToken)->getJson("/api/v1/announcements/{$createdId}");
        $res6->assertStatus(200)
            ->assertJsonPath('data.id', $createdId)
            ->assertJsonPath('data.title', 'Module 12 Test Announcement');

        // 7. PUT /announcements/{id} (admin) -> 200 updated title
        app('auth')->forgetGuards();
        $res7 = $this->withToken($this->adminToken)->putJson("/api/v1/announcements/{$createdId}", [
            'title' => 'Module 12 Test Announcement (Updated)',
        ]);
        $res7->assertStatus(200)
            ->assertJsonPath('data.title', 'Module 12 Test Announcement (Updated)');

        // 8. DELETE /announcements/{id} (admin) -> 200 deleted from DB
        app('auth')->forgetGuards();
        $res8 = $this->withToken($this->adminToken)->deleteJson("/api/v1/announcements/{$createdId}");
        $res8->assertStatus(200);

        // 9. GET /announcements/{id} (student) -> 404 confirms deletion
        app('auth')->forgetGuards();
        $res9 = $this->withToken($this->studentToken)->getJson("/api/v1/announcements/{$createdId}");
        $res9->assertStatus(404);
    }

    // ── PART B — Event Controller — All 8 Tests & Checkpoint B ──

    public function test_part_b_events_and_rsvp_full_flow(): void
    {
        // 1. GET /events (student) -> 200 with computed fields
        app('auth')->forgetGuards();
        $res1 = $this->withToken($this->studentToken)->getJson('/api/v1/events');
        $res1->assertStatus(200);
        $this->assertNotEmpty($res1->json('data'));
        $e0 = $res1->json('data.0');
        $this->assertArrayHasKey('rsvp_count', $e0);
        $this->assertArrayHasKey('seats_available', $e0);
        $this->assertArrayHasKey('is_full', $e0);

        // 2. POST /events (student) -> 403 Forbidden
        $res2 = $this->withToken($this->studentToken)->postJson('/api/v1/events', [
            'title' => 'Student Event Attempt',
            'description' => 'Should fail',
            'location' => 'Room 101',
            'date' => now()->addDays(5)->toDateString(),
            'time_start' => '09:00:00',
            'time_end' => '12:00:00',
            'category' => 'Academic',
            'capacity' => 20,
        ]);
        $res2->assertStatus(403);

        // 3. POST /events (faculty) -> 201 Created (save event_id)
        app('auth')->forgetGuards();
        $res3 = $this->withToken($this->facultyToken)->postJson('/api/v1/events', [
            'title' => 'Module 12 Test Event',
            'description' => 'Test event.',
            'location' => 'IT Auditorium',
            'date' => now()->addDays(20)->toDateString(),
            'time_start' => '09:00:00',
            'time_end' => '17:00:00',
            'category' => 'Academic',
            'capacity' => 50,
        ]);
        $res3->assertStatus(201)
            ->assertJsonPath('data.title', 'Module 12 Test Event')
            ->assertJsonPath('data.seats_available', 50)
            ->assertJsonPath('data.is_full', false);
        $eventId = $res3->json('data.id');

        // 4. GET /events/{id} (student) -> 200 single event with computed fields
        app('auth')->forgetGuards();
        $res4 = $this->withToken($this->studentToken)->getJson("/api/v1/events/{$eventId}");
        $res4->assertStatus(200)
            ->assertJsonPath('data.id', $eventId)
            ->assertJsonPath('data.seats_available', 50)
            ->assertJsonPath('data.is_full', false);

        // 5. POST /events/{id}/rsvp (student) -> 201 RSVP confirmed
        $res5 = $this->withToken($this->studentToken)->postJson("/api/v1/events/{$eventId}/rsvp");
        $res5->assertStatus(201)
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.event_id', $eventId);

        // 6. POST /events/{id}/rsvp again (student) -> 409 already RSVPed
        $res6 = $this->withToken($this->studentToken)->postJson("/api/v1/events/{$eventId}/rsvp");
        $res6->assertStatus(409)
            ->assertJsonPath('message', 'You have already RSVPed to this event.');

        // 7. PUT /events/{id} (faculty) -> 200 updated
        app('auth')->forgetGuards();
        $res7 = $this->withToken($this->facultyToken)->putJson("/api/v1/events/{$eventId}", [
            'location' => 'Main Auditorium',
        ]);
        $res7->assertStatus(200)
            ->assertJsonPath('data.location', 'Main Auditorium');

        // 8. DELETE /events/{id} (faculty) -> 200 deleted
        $res8 = $this->withToken($this->facultyToken)->deleteJson("/api/v1/events/{$eventId}");
        $res8->assertStatus(200);

        // Confirm 404 after delete
        app('auth')->forgetGuards();
        $this->withToken($this->studentToken)->getJson("/api/v1/events/{$eventId}")->assertStatus(404);
    }

    public function test_part_b_rsvp_capacity_and_deadline_checks(): void
    {
        // Test Capacity limit (CHECK 2)
        $fullEvent = Event::create([
            'user_id' => $this->faculty->id,
            'title' => 'Exclusive Capacity Test',
            'description' => 'Only 1 seat',
            'location' => 'Lab 1',
            'date' => now()->addDays(10)->toDateString(),
            'time_start' => '10:00:00',
            'time_end' => '12:00:00',
            'category' => 'Workshop',
            'capacity' => 1,
            'status' => 'upcoming',
        ]);

        // Student 1 fills capacity
        app('auth')->forgetGuards();
        $this->withToken($this->studentToken)->postJson("/api/v1/events/{$fullEvent->id}/rsvp")->assertStatus(201);

        // Student 2 tries -> 409 This event is fully booked.
        $student2 = User::firstOrCreate(['email' => 'student2@university.edu'], [
            'name' => 'Student 2', 'password' => bcrypt('password123'), 'role' => 'student',
        ]);
        $token2 = $student2->createToken('student2')->plainTextToken;

        app('auth')->forgetGuards();
        $resCap = $this->withToken($token2)->postJson("/api/v1/events/{$fullEvent->id}/rsvp");
        $resCap->assertStatus(409)
            ->assertJsonPath('message', 'This event is fully booked.');

        // Test Registration Deadline passed (CHECK 3)
        $expiredEvent = Event::create([
            'user_id' => $this->faculty->id,
            'title' => 'Expired Deadline Event',
            'description' => 'Deadline yesterday',
            'location' => 'Hall B',
            'date' => now()->addDays(5)->toDateString(),
            'time_start' => '10:00:00',
            'time_end' => '12:00:00',
            'category' => 'Seminar',
            'capacity' => 100,
            'registration_deadline' => now()->subDay()->toDateString(),
            'status' => 'upcoming',
        ]);

        app('auth')->forgetGuards();
        $resDeadline = $this->withToken($token2)->postJson("/api/v1/events/{$expiredEvent->id}/rsvp");
        $resDeadline->assertStatus(422)
            ->assertJsonPath('message', 'Registration deadline has passed.');
    }

    // ── PART C — Schedule Controller — All 3 Tests & Checkpoint C ──

    public function test_part_c_schedule_day_ordering_and_isolation(): void
    {
        // 1. GET /schedules (student) -> 200 7 day buckets, Monday first
        app('auth')->forgetGuards();
        $res1 = $this->withToken($this->studentToken)->getJson('/api/v1/schedules');
        $res1->assertStatus(200)
            ->assertJsonPath('success', true);
        $weekly = $res1->json('data.weekly_schedule');
        $this->assertCount(7, $weekly);
        $this->assertEquals('Monday', $weekly[0]['day']);
        $this->assertEquals('Tuesday', $weekly[1]['day']);
        $this->assertEquals('Wednesday', $weekly[2]['day']);
        $this->assertEquals('Thursday', $weekly[3]['day']);
        $this->assertEquals('Friday', $weekly[4]['day']);
        $this->assertEquals('Saturday', $weekly[5]['day']);
        $this->assertEquals('Sunday', $weekly[6]['day']);

        // Check summary structure
        $res1->assertJsonStructure([
            'data' => [
                'student' => ['id', 'name', 'student_id'],
                'weekly_schedule',
                'summary' => ['total_subjects', 'total_units', 'school_year', 'semester'],
            ],
        ]);
        $this->assertEquals('2025-2026', $res1->json('data.summary.school_year'));
        $this->assertEquals('1st', $res1->json('data.summary.semester'));

        // 2. GET /schedules?day=Monday (student) -> 200 only Monday classes
        $res2 = $this->withToken($this->studentToken)->getJson('/api/v1/schedules?day=Monday');
        $res2->assertStatus(200);

        // 3. GET /schedules (admin) -> 200 7 empty day buckets (isolation check)
        app('auth')->forgetGuards();
        $res3 = $this->withToken($this->adminToken)->getJson('/api/v1/schedules');
        $res3->assertStatus(200);
        $adminWeekly = $res3->json('data.weekly_schedule');
        $this->assertCount(7, $adminWeekly);
        foreach ($adminWeekly as $dayBucket) {
            $this->assertEmpty($dayBucket['classes']);
        }
        $this->assertEquals(0, $res3->json('data.summary.total_subjects'));
    }

    // ── PART D — Notification Controller — All 7 Tests & Checkpoint D ──

    public function test_part_d_notification_lifecycle_and_idor_protection(): void
    {
        // Ensure student has a test notification
        $studentNotif = Notification::create([
            'user_id' => $this->student->id,
            'title' => 'Test Notification For Checkpoint D',
            'message' => 'Please review this test message.',
            'type' => 'warning',
            'is_read' => false,
        ]);

        // 1. GET /notifications (student) -> 200 unread_count + notifications
        app('auth')->forgetGuards();
        $res1 = $this->withToken($this->studentToken)->getJson('/api/v1/notifications');
        $res1->assertStatus(200)
            ->assertJsonPath('success', true);
        $initialUnread = $res1->json('data.unread_count');
        $this->assertGreaterThanOrEqual(1, $initialUnread);

        // 2. GET /notifications?unread=true (student) -> 200 only unread
        $res2 = $this->withToken($this->studentToken)->getJson('/api/v1/notifications?unread=true');
        $res2->assertStatus(200);
        foreach ($res2->json('data.notifications') as $n) {
            $this->assertFalse((bool) $n['is_read']);
        }

        // 3. GET /notifications?type=warning (student) -> 200 only warning type
        $res3 = $this->withToken($this->studentToken)->getJson('/api/v1/notifications?type=warning');
        $res3->assertStatus(200);
        foreach ($res3->json('data.notifications') as $n) {
            $this->assertEquals('warning', $n['type']);
        }

        // 4. PATCH /notifications/{id}/read (student) -> 200 is_read=true, read_at timestamp set
        $res4 = $this->withToken($this->studentToken)->patchJson("/api/v1/notifications/{$studentNotif->id}/read");
        $res4->assertStatus(200)
            ->assertJsonPath('data.is_read', true);
        $this->assertNotNull($res4->json('data.read_at'));

        // 5. GET /notifications?unread=true -> unread_count decreased
        $res5 = $this->withToken($this->studentToken)->getJson('/api/v1/notifications?unread=true');
        $res5->assertStatus(200);
        $this->assertEquals($initialUnread - 1, $res5->json('data.unread_count'));

        // 6. IDOR Security Test: Admin attempts to access student's notification -> 404
        app('auth')->forgetGuards();
        $resIdor = $this->withToken($this->adminToken)->getJson("/api/v1/notifications/{$studentNotif->id}");
        $resIdor->assertStatus(404);

        // 7. DELETE /notifications/{id} (student) -> 200 deleted
        app('auth')->forgetGuards();
        $res6 = $this->withToken($this->studentToken)->deleteJson("/api/v1/notifications/{$studentNotif->id}");
        $res6->assertStatus(200);

        // 8. GET /notifications/{id} (student) -> 404 confirms deletion
        $this->withToken($this->studentToken)->getJson("/api/v1/notifications/{$studentNotif->id}")->assertStatus(404);
    }

    // ── PART E — Chatbot Controller — All 4 Tests & Checkpoint E ──

    public function test_part_e_chatbot_persistence_rules_and_history(): void
    {
        // 1. POST /chatbot {"message":"Hello"} -> 200 greeting response + conversation_id generated
        app('auth')->forgetGuards();
        $res1 = $this->withToken($this->studentToken)->postJson('/api/v1/chatbot', [
            'message' => 'Hello',
        ]);
        $res1->assertStatus(200)
            ->assertJsonPath('data.bot_name', 'Campus')
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'id',
                    'conversation_id',
                    'user_message',
                    'bot_response',
                    'bot_name',
                    'response_at',
                    'powered_by',
                    'suggestions',
                ],
            ]);
        $this->assertStringContainsString('Hello! I am Campus', $res1->json('data.bot_response'));
        $convId = $res1->json('data.conversation_id');
        $this->assertNotEmpty($convId);

        // 2. POST /chatbot {"message":"When is enrollment?"} -> 200 enrollment info
        $res2 = $this->withToken($this->studentToken)->postJson('/api/v1/chatbot', [
            'message' => 'When is enrollment?',
        ]);
        $res2->assertStatus(200);
        $this->assertStringContainsString('Enrollment for 1st Semester is open', $res2->json('data.bot_response'));

        // 3. POST /chatbot {"message":"Tell me about events"} -> 200 events info
        $res3 = $this->withToken($this->studentToken)->postJson('/api/v1/chatbot', [
            'message' => 'Tell me about events',
        ]);
        $res3->assertStatus(200);
        $this->assertStringContainsString('Upcoming events are in the Events section', $res3->json('data.bot_response'));

        // 4. GET /chatbot/history -> 200 retrieves messages sent
        $resHistory = $this->withToken($this->studentToken)->getJson('/api/v1/chatbot/history');
        $resHistory->assertStatus(200)
            ->assertJsonPath('success', true);
        $this->assertGreaterThanOrEqual(3, count($resHistory->json('data')));

        // 5. Test conversation grouping with specific conversation_id
        $customConvId = 'test_conv_m12_001';
        $resGroup1 = $this->withToken($this->studentToken)->postJson('/api/v1/chatbot', [
            'message' => 'What is the enrollment deadline?',
            'conversation_id' => $customConvId,
        ]);
        $resGroup1->assertStatus(200)
            ->assertJsonPath('data.conversation_id', $customConvId);

        $resGroup2 = $this->withToken($this->studentToken)->postJson('/api/v1/chatbot', [
            'message' => 'Where is the library located?',
            'conversation_id' => $customConvId,
        ]);
        $resGroup2->assertStatus(200)
            ->assertJsonPath('data.conversation_id', $customConvId);

        $groupedInDb = ChatbotMessage::where('conversation_id', $customConvId)->count();
        $this->assertEquals(2, $groupedInDb);
    }
}

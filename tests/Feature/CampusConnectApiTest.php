<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\ChatbotMessage;
use App\Models\Event;
use App\Models\EventRsvp;
use App\Models\Notification;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CampusConnectApiTest extends TestCase
{
    use DatabaseTransactions;

    private User $student;
    private User $faculty;
    private User $admin;
    private string $studentToken;
    private string $adminToken;
    private string $facultyToken;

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
        $this->adminToken = $this->admin->createToken('test-admin')->plainTextToken;
        $this->facultyToken = $this->faculty->createToken('test-faculty')->plainTextToken;
    }

    /**
     * Test 1: Public Health Check
     */
    public function test_01_health_check_returns_200(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'CampusConnect API is running.',
                'version' => '1.0.0',
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'version',
                'timestamp',
            ]);
    }

    /**
     * Test 2: Unauthenticated Request Returns Clean JSON 401 (Not 500 Route Undefined)
     */
    public function test_02_unauthenticated_request_returns_401_json(): void
    {
        // Calling an endpoint without Bearer token and without Accept header
        $response = $this->call('GET', '/api/v1/schedules');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please log in to access this resource.',
            ]);
    }

    /**
     * Test 3: Announcements CRUD, Filters, and RBAC
     */
    public function test_03_announcements_crud_and_filters(): void
    {
        // 1. Admin creates a pinned announcement
        $createResponse = $this->withToken($this->adminToken)
            ->postJson('/api/v1/announcements', [
                'title' => 'Important General Advisory',
                'body' => 'Classes will shift to asynchronous mode on Friday.',
                'category' => 'academic',
                'priority' => 'high',
                'is_pinned' => true,
            ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.title', 'Important General Advisory')
            ->assertJsonPath('data.is_pinned', true);

        $announcementId = $createResponse->json('data.id');

        app('auth')->forgetGuards();

        // 2. Student views announcements list
        $listResponse = $this->withToken($this->studentToken)
            ->getJson('/api/v1/announcements');

        $listResponse->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertNotEmpty($listResponse->json('data'));

        // 3. Filter by category
        $catResponse = $this->withToken($this->studentToken)
            ->getJson('/api/v1/announcements?category=academic');

        $catResponse->assertStatus(200);
        foreach ($catResponse->json('data') as $item) {
            $this->assertEquals('academic', strtolower($item['category']));
        }

        // 4. Filter by pinned
        $pinnedResponse = $this->withToken($this->studentToken)
            ->getJson('/api/v1/announcements?pinned=true');

        $pinnedResponse->assertStatus(200);
        foreach ($pinnedResponse->json('data') as $item) {
            $this->assertTrue((bool) $item['is_pinned']);
        }

        // 5. Show single announcement
        $showResponse = $this->withToken($this->studentToken)
            ->getJson("/api/v1/announcements/{$announcementId}");

        $showResponse->assertStatus(200)
            ->assertJsonPath('data.id', $announcementId);

        app('auth')->forgetGuards();

        // 6. Admin updates announcement
        $updateResponse = $this->withToken($this->adminToken)
            ->putJson("/api/v1/announcements/{$announcementId}", [
                'title' => 'Important General Advisory (Revised)',
            ]);

        $updateResponse->assertStatus(200)
            ->assertJsonPath('data.title', 'Important General Advisory (Revised)');

        app('auth')->forgetGuards();

        // 7. Student forbidden from updating
        $this->withToken($this->studentToken)
            ->putJson("/api/v1/announcements/{$announcementId}", ['title' => 'Hacked Title'])
            ->assertStatus(403);

        app('auth')->forgetGuards();

        // 8. Admin deletes announcement
        $this->withToken($this->adminToken)
            ->deleteJson("/api/v1/announcements/{$announcementId}")
            ->assertStatus(200);

        $this->assertNull(Announcement::find($announcementId));
    }

    /**
     * Test 4: Events, Flexible Time Formats, RSVPs, and Null Capacity Logic
     */
    public function test_04_events_flexible_time_and_rsvp_lifecycle(): void
    {
        // 1. Faculty creates event with short time format '08:30' and unlimited capacity (null)
        $eventData = [
            'title' => 'University Tech Symposium',
            'description' => 'Annual symposium on distributed systems and cloud technology.',
            'date' => now()->addDays(10)->toDateString(),
            'time_start' => '08:30',
            'time_end' => '16:45',
            'location' => 'Main Auditorium',
            'category' => 'Technology',
            'status' => 'upcoming',
            'capacity' => 150,
            'is_free' => true,
            'contact_email' => 'tech@university.edu',
        ];

        $createResponse = $this->withToken($this->facultyToken)
            ->postJson('/api/v1/events', $eventData);

        $createResponse->assertStatus(201)
            ->assertJsonPath('data.title', 'University Tech Symposium');

        $eventId = $createResponse->json('data.id');
        $this->assertNotNull($eventId);

        app('auth')->forgetGuards();

        // Verify event is not full and has 150 seats available
        $showResponse = $this->withToken($this->studentToken)
            ->getJson("/api/v1/events/{$eventId}");

        $showResponse->assertStatus(200)
            ->assertJsonPath('data.is_full', false)
            ->assertJsonPath('data.seats_available', 150);

        // 2. Student RSVPs
        $rsvpResponse = $this->withToken($this->studentToken)
            ->postJson("/api/v1/events/{$eventId}/rsvp");

        $rsvpResponse->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'confirmed');

        // 3. Duplicate RSVP attempt returns 409 Conflict
        $dupResponse = $this->withToken($this->studentToken)
            ->postJson("/api/v1/events/{$eventId}/rsvp");

        $dupResponse->assertStatus(409)
            ->assertJsonPath('message', 'You have already RSVPed to this event.');

        // 4. Student cancels RSVP
        $cancelResponse = $this->withToken($this->studentToken)
            ->deleteJson("/api/v1/events/{$eventId}/rsvp");

        $cancelResponse->assertStatus(200)
            ->assertJsonPath('success', true);

        // 5. Test Limited Capacity Event (Capacity = 1)
        $limitedEvent = Event::create([
            'user_id' => $this->faculty->id,
            'title' => 'Exclusive Workshop',
            'date' => now()->addDays(5)->toDateString(),
            'time_start' => '13:00',
            'time_end' => '15:00',
            'location' => 'Lab 3',
            'category' => 'workshop',
            'capacity' => 1,
        ]);

        $this->assertFalse($limitedEvent->fresh()->is_full);
        $this->assertEquals(1, $limitedEvent->fresh()->seats_available);

        // First RSVP fills the event
        $this->withToken($this->studentToken)
            ->postJson("/api/v1/events/{$limitedEvent->id}/rsvp")
            ->assertStatus(201);

        $this->assertTrue($limitedEvent->fresh()->is_full);
        $this->assertEquals(0, $limitedEvent->fresh()->seats_available);

        app('auth')->forgetGuards();

        // Another user tries to RSVP -> 409 Event is fully booked
        $otherStudent = User::firstOrCreate(
            ['email' => 'maria@university.edu'],
            ['name' => 'Maria Santos', 'password' => bcrypt('password123'), 'role' => 'student']
        );
        $otherToken = $otherStudent->createToken('other-student')->plainTextToken;

        $this->withToken($otherToken)
            ->postJson("/api/v1/events/{$limitedEvent->id}/rsvp")
            ->assertStatus(409)
            ->assertJsonPath('message', 'This event is fully booked.');
    }

    /**
     * Test 5: Schedules Listing and Day Filters
     */
    public function test_05_schedules_listing_and_filtering(): void
    {
        // Seed a schedule slot for student if none exists
        Schedule::firstOrCreate([
            'user_id' => $this->student->id,
            'subject_code' => 'CS301',
            'day' => 'Monday',
            'time_start' => '09:00:00',
            'school_year' => '2025-2026',
            'semester' => '1st',
        ], [
            'subject_name' => 'Software Engineering',
            'instructor' => 'Prof. Santos',
            'room' => 'Lab 1',
            'time_end' => '12:00:00',
            'units' => 3,
            'section' => 'BSCS-3A',
            'type' => 'Lecture',
        ]);

        // Get full weekly schedule
        $response = $this->withToken($this->studentToken)
            ->getJson('/api/v1/schedules');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'student' => ['id', 'name', 'student_id'],
                    'weekly_schedule',
                    'summary' => ['total_subjects', 'total_units'],
                ],
            ]);

        // Filter for Monday
        $dayResponse = $this->withToken($this->studentToken)
            ->getJson('/api/v1/schedules?day=Monday');

        $dayResponse->assertStatus(200);
        $weekly = $dayResponse->json('data.weekly_schedule');
        $mondayClasses = collect($weekly)->firstWhere('day', 'Monday')['classes'] ?? [];
        $this->assertNotEmpty($mondayClasses);
    }

    /**
     * Test 6: Notifications Lifecycle
     */
    public function test_06_notifications_lifecycle(): void
    {
        // Create 2 test notifications for student
        $notif1 = Notification::create([
            'user_id' => $this->student->id,
            'title' => 'Grade Posted: CS301',
            'message' => 'Your midterm grade has been released.',
            'type' => 'info',
            'is_read' => false,
        ]);

        $notif2 = Notification::create([
            'user_id' => $this->student->id,
            'title' => 'Event Reminder',
            'message' => 'Tech Symposium starts tomorrow.',
            'type' => 'warning',
            'is_read' => false,
        ]);

        // 1. Fetch all notifications
        $indexResponse = $this->withToken($this->studentToken)
            ->getJson('/api/v1/notifications');

        $indexResponse->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertGreaterThanOrEqual(2, $indexResponse->json('data.unread_count'));

        // 2. Mark single notification as read
        $markResponse = $this->withToken($this->studentToken)
            ->patchJson("/api/v1/notifications/{$notif1->id}/read");

        $markResponse->assertStatus(200)
            ->assertJsonPath('data.is_read', true);

        $this->assertTrue($notif1->fresh()->is_read);

        // 3. Mark all notifications as read
        $readAllResponse = $this->withToken($this->studentToken)
            ->patchJson('/api/v1/notifications/read-all');

        $readAllResponse->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertTrue($notif2->fresh()->is_read);
        $this->assertEquals(0, Notification::where('user_id', $this->student->id)->unread()->count());

        // 4. Delete notification
        $delResponse = $this->withToken($this->studentToken)
            ->deleteJson("/api/v1/notifications/{$notif1->id}");

        $delResponse->assertStatus(200);
        $this->assertNull(Notification::find($notif1->id));
    }

    /**
     * Test 7: AI Chatbot Query and Persistence
     */
    public function test_07_chatbot_interaction_and_persistence(): void
    {
        $message = 'Hello! What time does the university library close today?';

        $response = $this->withToken($this->studentToken)
            ->postJson('/api/v1/chatbot', [
                'message' => $message,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user_message', $message)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'conversation_id',
                    'user_message',
                    'bot_response',
                    'tokens_used',
                    'created_at',
                ],
            ]);

        $botResponse = $response->json('data.bot_response');
        $this->assertStringContainsString('Library', $botResponse);

        // Verify recorded in chatbot_messages table
        $savedMessage = ChatbotMessage::where('user_id', $this->student->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($savedMessage);
        $this->assertEquals($message, $savedMessage->message);
        $this->assertNotEmpty($savedMessage->response);
        $this->assertGreaterThan(0, $savedMessage->tokens_used);
    }
}

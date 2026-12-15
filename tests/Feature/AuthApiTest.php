<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private User $faculty;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::firstOrCreate(
            ['email' => 'admin@university.edu'],
            [
                'name' => 'System Administrator',
                'password' => Hash::make('admin@2025'),
                'role' => 'admin',
                'email_verified_at' => now(),
            ]
        );

        $this->faculty = User::firstOrCreate(
            ['email' => 'msantos@university.edu'],
            [
                'name' => 'Prof. Maria Santos',
                'password' => Hash::make('faculty@2025'),
                'role' => 'faculty',
                'email_verified_at' => now(),
            ]
        );

        $this->student = User::firstOrCreate(
            ['email' => 'student@university.edu'],
            [
                'name' => 'Juan dela Cruz',
                'password' => Hash::make('password123'),
                'role' => 'student',
                'student_id' => '2021-00123',
                'email_verified_at' => now(),
            ]
        );
    }

    /**
     * Test 1: Register new user (POST /api/v1/auth/register)
     */
    public function test_01_register_new_user_success(): void
    {
        $uniqueEmail = 'new_student_' . uniqid() . '@university.edu';

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Test Student',
            'email' => $uniqueEmail,
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
            'student_id' => '2025-00001',
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Account created successfully. Welcome to CampusConnect!',
                'data' => [
                    'user' => [
                        'name' => 'Test Student',
                        'email' => $uniqueEmail,
                        'student_id' => '2025-00001',
                        'role' => 'student',
                    ],
                    'token_type' => 'Bearer',
                ],
            ]);

        $this->assertArrayNotHasKey('password', $response->json('data.user'));
        $this->assertNotEmpty($response->json('data.token'));

        $newUser = User::where('email', $uniqueEmail)->first();
        $this->assertNotNull($newUser);
        $this->assertStringStartsWith('$2y$', $newUser->password);
        $this->assertNotEquals('SecurePass123!', $newUser->password);
        $this->assertTrue(Hash::check('SecurePass123!', $newUser->password));
    }

    /**
     * Test 2: Register duplicate email returns 422
     */
    public function test_02_register_duplicate_email_fails(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Another Student',
            'email' => $this->student->email,
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    /**
     * Test 2b: Register with password confirmation mismatch returns 422
     */
    public function test_02b_register_password_mismatch_fails(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Mismatch Student',
            'email' => 'mismatch_' . uniqid() . '@university.edu',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'DifferentPass123!',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    /**
     * Test 3: Login with new account returns 200 and token
     */
    public function test_03_login_with_valid_credentials(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'student@university.edu',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'user' => [
                        'email' => 'student@university.edu',
                        'role' => 'student',
                    ],
                    'token_type' => 'Bearer',
                ],
            ]);

        $this->assertNotEmpty($response->json('data.token'));
        $this->assertArrayNotHasKey('password', $response->json('data.user'));
    }

    /**
     * Test 4: Login with wrong password returns 401 (generic message)
     */
    public function test_04_login_wrong_password_returns_401(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'student@university.edu',
            'password' => 'wrongpassword',
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Invalid credentials. Please check your email and password.',
            ]);
    }

    /**
     * Test 4b: Login with non-existent email returns identical 401 generic message
     */
    public function test_04b_login_non_existent_email_returns_401(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'nobody@university.edu',
            'password' => 'password123',
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Invalid credentials. Please check your email and password.',
            ]);
    }

    /**
     * Test 4c: Login single-session enforcement: revokes previous tokens
     */
    public function test_04c_login_revokes_previous_tokens(): void
    {
        // First login
        $this->postJson('/api/v1/auth/login', [
            'email' => 'student@university.edu',
            'password' => 'password123',
        ]);

        $tokensCountAfterFirst = $this->student->fresh()->tokens()->count();
        $this->assertEquals(1, $tokensCountAfterFirst);

        // Second login with same account
        $this->postJson('/api/v1/auth/login', [
            'email' => 'student@university.edu',
            'password' => 'password123',
        ]);

        $tokensCountAfterSecond = $this->student->fresh()->tokens()->count();
        $this->assertEquals(1, $tokensCountAfterSecond);
    }

    /**
     * Test 5: Get profile (/me) returns 200 without password
     */
    public function test_05_get_profile_me_returns_profile_without_password(): void
    {
        $token = $this->student->createToken('campusconnect-mobile')->plainTextToken;

        $response = $this->withToken($token)
            ->getJson('/api/v1/auth/me');

        $response->assertStatus(200)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJson([
                'success' => true,
                'message' => 'Profile retrieved successfully.',
                'data' => [
                    'id' => $this->student->id,
                    'name' => $this->student->name,
                    'email' => $this->student->email,
                    'role' => 'student',
                ],
            ]);

        $this->assertArrayNotHasKey('password', $response->json('data'));
    }

    /**
     * Test 6: Update profile name persists change
     */
    public function test_06_update_profile_name(): void
    {
        $token = $this->student->createToken('campusconnect-mobile')->plainTextToken;
        $updatedName = 'Juan Updated Dela Cruz';

        $response = $this->withToken($token)
            ->putJson('/api/v1/auth/profile', [
                'name' => $updatedName,
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Profile updated successfully.',
                'data' => [
                    'name' => $updatedName,
                ],
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $this->student->id,
            'name' => $updatedName,
        ]);
    }

    /**
     * Test 7: Admin login returns 200 with admin token
     */
    public function test_07_admin_login(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@university.edu',
            'password' => 'admin@2025',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'user' => [
                        'email' => 'admin@university.edu',
                        'role' => 'admin',
                    ],
                ],
            ]);

        $this->assertNotEmpty($response->json('data.token'));
    }

    /**
     * Test 8: Student cannot create announcement (403 Forbidden)
     */
    public function test_08_student_creates_announcement_forbidden(): void
    {
        $token = $this->student->createToken('campusconnect-mobile')->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/v1/announcements', [
                'title' => 'Student Announcement',
                'body' => 'Should fail',
                'category' => 'general',
            ]);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Administrator access required. You do not have permission to perform this action.',
            ]);
    }

    /**
     * Test 9: Admin creates announcement (201 Created)
     */
    public function test_09_admin_creates_announcement_success(): void
    {
        $token = $this->admin->createToken('campusconnect-mobile')->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/v1/announcements', [
                'title' => 'Official Campus Update',
                'body' => 'Important campus announcement for all students.',
                'category' => 'general',
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Announcement created successfully.',
                'data' => [
                    'title' => 'Official Campus Update',
                ],
            ]);
    }

    /**
     * Test 10: Faculty login returns 200 with faculty token
     */
    public function test_10_faculty_login(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'msantos@university.edu',
            'password' => 'faculty@2025',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'user' => [
                        'email' => 'msantos@university.edu',
                        'role' => 'faculty',
                    ],
                ],
            ]);

        $this->assertNotEmpty($response->json('data.token'));
    }

    /**
     * Test 11: Faculty creates event (201 Created)
     */
    public function test_11_faculty_creates_event_success(): void
    {
        $token = $this->faculty->createToken('campusconnect-mobile')->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/v1/events', [
                'title' => 'Faculty Research Seminar',
                'description' => 'Discussion on AI trends in education',
                'date' => now()->addDays(7)->toDateString(),
                'time_start' => '09:00:00',
                'time_end' => '12:00:00',
                'location' => 'Auditorium A',
                'category' => 'academic',
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Event created successfully.',
                'data' => [
                    'title' => 'Faculty Research Seminar',
                ],
            ]);
    }

    /**
     * Test 12: Student creates event (403 Forbidden)
     */
    public function test_12_student_creates_event_forbidden(): void
    {
        $token = $this->student->createToken('campusconnect-mobile')->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/v1/events', [
                'title' => 'Student Party',
                'date' => now()->addDays(3)->toDateString(),
                'time_start' => '17:00:00',
                'time_end' => '21:00:00',
                'location' => 'Quadrangle',
                'category' => 'social',
            ]);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Faculty or administrator access required.',
            ]);
    }

    /**
     * Test 13: Single-device logout deletes current token
     */
    public function test_13_single_logout_deletes_current_token(): void
    {
        $token = $this->student->createToken('campusconnect-mobile')->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/v1/auth/logout');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Logged out successfully. Your session has been ended.',
            ]);

        // Token should be gone
        $tokenId = (int) explode('|', $token)[0];
        $this->assertNull(PersonalAccessToken::find($tokenId));
    }

    /**
     * Test 14: Use revoked token returns 401 Unauthenticated
     */
    public function test_14_use_revoked_token_returns_401(): void
    {
        $token = $this->student->createToken('campusconnect-mobile')->plainTextToken;

        // Revoke token
        $this->withToken($token)->postJson('/api/v1/auth/logout');

        app('auth')->forgetGuards();

        // Request with revoked token
        $response = $this->withToken($token)
            ->getJson('/api/v1/auth/me');

        $response->assertStatus(401);
    }

    /**
     * Test 15: All-devices logout deletes all tokens for user
     */
    public function test_15_logout_all_devices(): void
    {
        $token1 = $this->admin->createToken('session-1')->plainTextToken;
        $this->admin->createToken('session-2');
        $this->admin->createToken('session-3');

        $initialCount = $this->admin->tokens()->count();
        $this->assertGreaterThanOrEqual(3, $initialCount);

        $response = $this->withToken($token1)
            ->postJson('/api/v1/auth/logout-all');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => "Logged out from {$initialCount} device(s) successfully.",
            ]);

        $this->assertEquals(0, $this->admin->fresh()->tokens()->count());
    }

    /**
     * Test Role helper methods on User model
     */
    public function test_user_role_helper_methods(): void
    {
        $this->assertTrue($this->admin->isAdmin());
        $this->assertFalse($this->admin->isFaculty());
        $this->assertFalse($this->admin->isStudent());
        $this->assertTrue($this->admin->isStaff());

        $this->assertFalse($this->faculty->isAdmin());
        $this->assertTrue($this->faculty->isFaculty());
        $this->assertFalse($this->faculty->isStudent());
        $this->assertTrue($this->faculty->isStaff());

        $this->assertFalse($this->student->isAdmin());
        $this->assertFalse($this->student->isFaculty());
        $this->assertTrue($this->student->isStudent());
        $this->assertFalse($this->student->isStaff());
    }

    /**
     * Test Admin can update and delete announcements, student cannot
     */
    public function test_announcement_crud_rbac(): void
    {
        $adminToken = $this->admin->createToken('admin-tok')->plainTextToken;
        $studentToken = $this->student->createToken('student-tok')->plainTextToken;

        $announcement = Announcement::create([
            'user_id' => $this->admin->id,
            'title' => 'Test Announcement',
            'body' => 'Body text',
            'category' => 'general',
        ]);

        // Student cannot update
        $this->withToken($studentToken)
            ->putJson("/api/v1/announcements/{$announcement->id}", ['title' => 'Student Edit'])
            ->assertStatus(403);

        // Student cannot delete
        $this->withToken($studentToken)
            ->deleteJson("/api/v1/announcements/{$announcement->id}")
            ->assertStatus(403);

        app('auth')->forgetGuards();

        // Admin can update
        $this->withToken($adminToken)
            ->putJson("/api/v1/announcements/{$announcement->id}", ['title' => 'Admin Updated'])
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'Admin Updated');

        app('auth')->forgetGuards();

        // Admin can delete
        $this->withToken($adminToken)
            ->deleteJson("/api/v1/announcements/{$announcement->id}")
            ->assertStatus(200);

        $this->assertNull(Announcement::find($announcement->id));
    }

    /**
     * Test Faculty and Admin can update and delete events, student cannot
     */
    public function test_event_crud_rbac(): void
    {
        $facultyToken = $this->faculty->createToken('faculty-tok')->plainTextToken;
        $studentToken = $this->student->createToken('student-tok')->plainTextToken;

        $event = Event::create([
            'user_id' => $this->faculty->id,
            'title' => 'Test Event',
            'date' => now()->addDays(5)->toDateString(),
            'time_start' => '10:00:00',
            'time_end' => '12:00:00',
            'location' => 'Room 101',
            'category' => 'academic',
        ]);

        // Student cannot update
        $this->withToken($studentToken)
            ->putJson("/api/v1/events/{$event->id}", ['title' => 'Student Edit'])
            ->assertStatus(403);

        // Student cannot delete
        $this->withToken($studentToken)
            ->deleteJson("/api/v1/events/{$event->id}")
            ->assertStatus(403);

        app('auth')->forgetGuards();

        // Faculty can update
        $this->withToken($facultyToken)
            ->putJson("/api/v1/events/{$event->id}", ['title' => 'Faculty Updated'])
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'Faculty Updated');

        app('auth')->forgetGuards();

        // Faculty can delete
        $this->withToken($facultyToken)
            ->deleteJson("/api/v1/events/{$event->id}")
            ->assertStatus(200);

        $this->assertNull(Event::find($event->id));
    }
}

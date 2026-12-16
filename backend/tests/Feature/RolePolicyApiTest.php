<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class RolePolicyApiTest extends TestCase
{
    public function test_register_rejects_role_escalation_payload(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Escalator',
            'email' => 'escalator_'.uniqid().'@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'role' => 'admin',
        ])->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_register_always_creates_student(): void
    {
        $email = 'student_'.uniqid().'@example.com';
        $this->postJson('/api/v1/auth/register', [
            'name' => 'New Student',
            'email' => $email,
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertCreated()
            ->assertJsonPath('data.user.role', 'student');

        $this->assertDatabaseHas('users', ['email' => $email, 'role' => 'student']);
    }

    public function test_student_cannot_access_students_crud(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $token = $student->createToken('t')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/students')->assertForbidden();
    }

    public function test_admin_can_create_faculty(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $token = $admin->createToken('t')->plainTextToken;
        $email = 'faculty_'.uniqid().'@example.com';

        $res = $this->withToken($token)->postJson('/api/v1/admin/faculty', [
            'name' => 'New Faculty',
            'email' => $email,
        ])->assertCreated()
            ->assertJsonPath('data.user.role', 'faculty')
            ->assertJsonPath('data.user.must_change_password', true)
            ->assertJsonPath('data.user.is_active', false);

        $this->assertNotEmpty($res->json('data.temporary_password'));
        $this->assertDatabaseHas('users', ['email' => $email, 'role' => 'faculty', 'is_active' => false]);

        $facultyId = (int) $res->json('data.user.id');
        $this->withToken($token)->patchJson("/api/v1/admin/users/{$facultyId}", [
            'is_active' => true,
        ])->assertOk()->assertJsonPath('data.user.is_active', true);
    }

    public function test_student_cannot_create_faculty(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $token = $student->createToken('t')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/admin/faculty', [
            'name' => 'Nope',
            'email' => 'nope_'.uniqid().'@example.com',
        ])->assertForbidden();
    }

    public function test_change_password_clears_must_change_flag(): void
    {
        $user = User::factory()->create([
            'role' => 'faculty',
            'password' => 'TempPass123!',
            'must_change_password' => true,
            'is_active' => true,
        ]);
        $token = $user->createToken('t')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/change-password', [
            'current_password' => 'TempPass123!',
            'password' => 'NewPass123!',
            'password_confirmation' => 'NewPass123!',
        ])->assertOk()
            ->assertJsonPath('data.user.must_change_password', false);
    }

    public function test_faculty_can_create_own_announcement_but_not_edit_others(): void
    {
        $faculty = User::factory()->create(['role' => 'faculty', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'faculty', 'is_active' => true]);
        $token = $faculty->createToken('t')->plainTextToken;
        $otherToken = $other->createToken('t')->plainTextToken;

        $created = $this->withToken($token)->postJson('/api/v1/announcements', [
            'title' => 'Faculty Note',
            'body' => 'Body text',
            'category' => 'Academic',
            'priority' => 'medium',
        ])->assertCreated();

        $id = (int) $created->json('data.id');
        $this->assertSame($faculty->id, (int) $created->json('data.user_id'));
        $this->assertNotSame($faculty->id, $other->id);

        $this->actingAs($other, 'sanctum')->putJson("/api/v1/announcements/{$id}", [
            'title' => 'Hijack',
        ])->assertForbidden();

        $this->actingAs($faculty, 'sanctum')->putJson("/api/v1/announcements/{$id}", [
            'title' => 'Updated Note',
        ])->assertOk()->assertJsonPath('data.title', 'Updated Note');
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::factory()->create([
            'email' => 'inactive_'.uniqid().'@example.com',
            'password' => 'Password123!',
            'role' => 'student',
            'is_active' => false,
        ]);

        $email = User::query()->where('is_active', false)->latest('id')->value('email');

        $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => 'Password123!',
        ])->assertForbidden();
    }

    public function test_staff_can_create_schedule_entry(): void
    {
        $faculty = User::factory()->create(['role' => 'faculty', 'is_active' => true]);
        $student = User::factory()->create(['role' => 'student', 'is_active' => true]);
        $token = $faculty->createToken('t')->plainTextToken;

        $this->actingAs($faculty, 'sanctum')->postJson('/api/v1/schedules', [
            'user_id' => $student->id,
            'subject_code' => 'CS101',
            'subject_name' => 'Intro CS',
            'instructor' => 'Prof Test',
            'room' => 'R101',
            'day' => 'Monday',
            'time_start' => '09:00:00',
            'time_end' => '10:30:00',
            'units' => 3,
        ])->assertCreated();

        $this->actingAs($student, 'sanctum')->postJson('/api/v1/schedules', [
            'user_id' => $student->id,
            'subject_code' => 'CS102',
            'subject_name' => 'Nope',
            'instructor' => 'X',
            'room' => 'R1',
            'day' => 'Tuesday',
            'time_start' => '09:00:00',
            'time_end' => '10:00:00',
        ])->assertForbidden();
    }

    public function test_demo_admin_cannot_mutate_real_users(): void
    {
        $demoAdmin = User::factory()->create([
            'role' => 'admin',
            'email' => 'demo.admin.'.uniqid().'@campusconnect.test',
        ]);
        $realUser = User::factory()->create([
            'role' => 'faculty',
            'email' => 'real_'.uniqid().'@university.edu',
            'is_active' => true,
        ]);
        $token = $demoAdmin->createToken('t')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/admin/faculty', [
            'name' => 'Blocked',
            'email' => 'blocked_'.uniqid().'@university.edu',
        ])->assertForbidden();

        $this->withToken($token)->patchJson('/api/v1/admin/users/'.$realUser->id, [
            'is_active' => false,
        ])->assertForbidden();

        $syntheticEmail = 'demo.faculty.'.uniqid().'@campusconnect.test';
        $this->withToken($token)->postJson('/api/v1/admin/faculty', [
            'name' => 'Demo Faculty New',
            'email' => $syntheticEmail,
        ])->assertCreated()
            ->assertJsonPath('data.user.email', $syntheticEmail);
    }

    public function test_demo_admin_cannot_delete_non_synthetic_announcement(): void
    {
        $demoAdmin = User::factory()->create([
            'role' => 'admin',
            'email' => 'demo.admin.'.uniqid().'@campusconnect.test',
        ]);
        $realFaculty = User::factory()->create([
            'role' => 'faculty',
            'email' => 'real_fac_'.uniqid().'@university.edu',
        ]);
        $token = $demoAdmin->createToken('t')->plainTextToken;

        $create = $this->actingAs($realFaculty, 'sanctum')->postJson('/api/v1/announcements', [
            'title' => 'Real Announcement',
            'body' => 'Protected from demo admin.',
            'category' => 'Academic',
            'priority' => 'medium',
        ]);
        $create->assertCreated();
        $id = (int) $create->json('data.id');

        // Clear actingAs from create — Sanctum guard can otherwise keep real faculty.
        app('auth')->forgetGuards();
        $this->withToken($token)->deleteJson("/api/v1/announcements/{$id}")
            ->assertForbidden();
    }
}

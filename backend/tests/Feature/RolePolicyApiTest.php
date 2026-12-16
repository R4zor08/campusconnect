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
            ->assertJsonPath('data.user.must_change_password', true);

        $this->assertNotEmpty($res->json('data.temporary_password'));
        $this->assertDatabaseHas('users', ['email' => $email, 'role' => 'faculty']);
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
        ]);
        $token = $user->createToken('t')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/change-password', [
            'current_password' => 'TempPass123!',
            'password' => 'NewPass123!',
            'password_confirmation' => 'NewPass123!',
        ])->assertOk()
            ->assertJsonPath('data.user.must_change_password', false);
    }
}

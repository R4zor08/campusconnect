<?php

namespace Tests\Feature;

use App\Models\Schedule;
use App\Models\User;
use Tests\TestCase;

class ScheduleApiTest extends TestCase
{
    public function test_student_cannot_create_or_update_schedule(): void
    {
        $student = User::factory()->create(['role' => 'student', 'is_active' => true]);
        $token = $student->createToken('t')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/schedules', $this->payload($student->id))
            ->assertForbidden();

        $row = Schedule::query()->create([
            ...$this->payload($student->id),
            'time_start' => '08:00:00',
            'time_end' => '09:00:00',
            'semester' => '1st',
            'school_year' => '2025-2026',
        ]);

        $this->withToken($token)->putJson('/api/v1/schedules/'.$row->id, [
            'subject_name' => 'Hacked',
            'time_start' => '10:00:00',
            'time_end' => '11:00:00',
        ])->assertForbidden();
    }

    public function test_faculty_can_create_and_update_with_normalized_times(): void
    {
        $faculty = User::factory()->create(['role' => 'faculty', 'is_active' => true]);
        $student = User::factory()->create(['role' => 'student', 'is_active' => true]);
        $token = $faculty->createToken('t')->plainTextToken;

        // Unpadded H:i values like the UI used to send — must become H:i:s.
        $create = $this->withToken($token)->postJson('/api/v1/schedules', [
            ...$this->payload($student->id),
            'subject_code' => 'HCI-SYN-'.uniqid(),
            'time_start' => '7:30',
            'time_end' => '9:00',
        ])->assertCreated();

        $this->assertSame('07:30:00', $create->json('data.time_start'));
        $this->assertSame('09:00:00', $create->json('data.time_end'));
        $id = (int) $create->json('data.id');

        $update = $this->withToken($token)->putJson("/api/v1/schedules/{$id}", [
            'time_start' => '07:45',
            'time_end' => '09:15:00',
            'subject_name' => 'HCI Updated',
        ])->assertOk();

        $this->assertSame('07:45:00', $update->json('data.time_start'));
        $this->assertSame('09:15:00', $update->json('data.time_end'));
        $this->assertSame('HCI Updated', $update->json('data.subject_name'));

        $this->withToken($token)->deleteJson("/api/v1/schedules/{$id}")
            ->assertOk();
    }

    public function test_admin_can_create_and_update_schedule(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $student = User::factory()->create(['role' => 'student', 'is_active' => true]);
        $token = $admin->createToken('t')->plainTextToken;

        $create = $this->withToken($token)->postJson('/api/v1/schedules', [
            ...$this->payload($student->id),
            'subject_code' => 'ADM-SYN-'.uniqid(),
            'time_start' => '13:00:00',
            'time_end' => '14:30:00',
        ])->assertCreated();

        $id = (int) $create->json('data.id');

        $this->withToken($token)->putJson("/api/v1/schedules/{$id}", [
            'room' => 'Lab-2',
            'time_start' => '13:15:00',
            'time_end' => '14:45:00',
        ])->assertOk()
            ->assertJsonPath('data.room', 'Lab-2');

        $this->withToken($token)->deleteJson("/api/v1/schedules/{$id}")
            ->assertOk();
    }

    public function test_end_before_start_returns_field_errors(): void
    {
        $faculty = User::factory()->create(['role' => 'faculty', 'is_active' => true]);
        $student = User::factory()->create(['role' => 'student', 'is_active' => true]);
        $token = $faculty->createToken('t')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/schedules', [
            ...$this->payload($student->id),
            'time_start' => '10:00:00',
            'time_end' => '09:00:00',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['time_end']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(int $userId): array
    {
        return [
            'user_id' => $userId,
            'subject_code' => 'CS101',
            'subject_name' => 'Intro CS',
            'instructor' => 'Prof Test',
            'room' => 'R101',
            'day' => 'Monday',
            'time_start' => '09:00:00',
            'time_end' => '10:30:00',
            'units' => 3,
            'section' => 'A',
            'type' => 'Lecture',
        ];
    }
}

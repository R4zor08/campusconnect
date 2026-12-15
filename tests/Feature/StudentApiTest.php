<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class StudentApiTest extends TestCase
{
    use DatabaseTransactions;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $this->token = $user->createToken('campusconnect-mobile')->plainTextToken;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test Student',
            'email' => 'test_'.uniqid().'@nemsu.edu.ph',
            'course' => 'BSCS',
            'year_level' => 2,
            'student_number' => 'T-'.uniqid(),
        ], $overrides);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/students')->assertStatus(401);
    }

    public function test_index_returns_paginated_list(): void
    {
        Student::factory()->count(12)->create();

        $response = $this->withToken($this->token)->getJson('/api/v1/students?per_page=5');

        $response->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonStructure([
                'data' => [['id', 'name', 'email', 'course', 'year_level', 'student_number', 'created_at', 'updated_at']],
                'links',
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);
    }

    public function test_index_filters_by_search(): void
    {
        Student::factory()->create(['name' => 'Zzyzx Unique Searchname']);

        $this->withToken($this->token)
            ->getJson('/api/v1/students?search=Zzyzx')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Zzyzx Unique Searchname');
    }

    public function test_store_creates_student(): void
    {
        $data = $this->payload();

        $this->withToken($this->token)
            ->postJson('/api/v1/students', $data)
            ->assertStatus(201)
            ->assertJsonPath('data.email', $data['email'])
            ->assertJsonPath('data.year_level', 2);

        $this->assertDatabaseHas('students', ['email' => $data['email']]);
    }

    public function test_store_validates_input(): void
    {
        $existing = Student::factory()->create();

        $this->withToken($this->token)
            ->postJson('/api/v1/students', [
                'name' => '',
                'email' => $existing->email,
                'course' => '',
                'year_level' => 9,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'course', 'year_level'])
            ->assertJsonPath('errors.email.0', 'This email is already registered.');
    }

    public function test_show_returns_single_student(): void
    {
        $student = Student::factory()->create();

        $this->withToken($this->token)
            ->getJson("/api/v1/students/{$student->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $student->id);
    }

    public function test_show_missing_student_returns_404(): void
    {
        $this->withToken($this->token)
            ->getJson('/api/v1/students/999999')
            ->assertStatus(404);
    }

    public function test_update_allows_keeping_own_unique_fields(): void
    {
        $student = Student::factory()->create();

        $this->withToken($this->token)
            ->putJson("/api/v1/students/{$student->id}", $this->payload([
                'name' => 'Renamed Student',
                'email' => $student->email,
                'student_number' => $student->student_number,
            ]))
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed Student');

        $this->assertDatabaseHas('students', ['id' => $student->id, 'name' => 'Renamed Student']);
    }

    public function test_destroy_deletes_student(): void
    {
        $student = Student::factory()->create();

        $this->withToken($this->token)
            ->deleteJson("/api/v1/students/{$student->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('students', ['id' => $student->id]);
    }
}

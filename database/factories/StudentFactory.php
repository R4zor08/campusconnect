<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Student>
 */
class StudentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'course' => fake()->randomElement(['BSCS', 'BSIT', 'BSIS', 'BSEMC', 'BSCpE']),
            'year_level' => fake()->numberBetween(1, 4),
            'student_number' => fake()->unique()->numerify('2025-#####'),
        ];
    }
}

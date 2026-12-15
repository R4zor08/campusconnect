<?php

namespace Database\Seeders;

use App\Models\Student;
use Illuminate\Database\Seeder;

class StudentSeeder extends Seeder
{
    public function run(): void
    {
        $names = [
            'Juan dela Cruz', 'Maria Clara Santos', 'Jose Rizal Mercado', 'Andres Bonifacio',
            'Gabriela Silang', 'Emilio Aguinaldo', 'Apolinario Mabini', 'Melchora Aquino',
            'Antonio Luna', 'Gregorio del Pilar', 'Teresa Magbanua', 'Marcelo del Pilar',
            'Graciano Lopez Jaena', 'Juan Luna', 'Josefa Llanes Escoda', 'Diego Silang',
            'Lapu Lapu', 'Sultan Kudarat', 'Francisco Balagtas', 'Leona Florentino',
            'Trinidad Tecson', 'Macario Sakay', 'Jose Burgos', 'Paciano Rizal', 'Corazon Reyes',
        ];
        $courses = ['BSCS', 'BSIT', 'BSIS', 'BSEMC', 'BSCpE'];

        foreach ($names as $i => $name) {
            $slug = strtolower(str_replace(' ', '.', $name));

            Student::updateOrCreate(
                ['email' => "{$slug}@nemsu.edu.ph"],
                [
                    'name' => $name,
                    'course' => $courses[$i % count($courses)],
                    'year_level' => ($i % 4) + 1,
                    'student_number' => sprintf('2025-%05d', $i + 1),
                ]
            );
        }
    }
}

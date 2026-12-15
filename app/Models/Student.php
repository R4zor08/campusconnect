<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Student extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'email',
        'course',
        'year_level',
        'student_number',
    ];

    protected function casts(): array
    {
        return [
            'year_level' => 'integer',
        ];
    }
}

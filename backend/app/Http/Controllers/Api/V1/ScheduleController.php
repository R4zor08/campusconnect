<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponseTrait;
use App\Models\Schedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleController extends Controller
{
    use ApiResponseTrait;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Schedule::where('user_id', $user->id)->currentSemester();

        if ($request->has('day')) {
            $query->forDay(ucfirst(strtolower($request->query('day'))));
        }

        // Portable day ordering (MySQL FIELD() is not available on SQLite test DB / some hosts).
        $dayOrder = [
            'Monday' => 1,
            'Tuesday' => 2,
            'Wednesday' => 3,
            'Thursday' => 4,
            'Friday' => 5,
            'Saturday' => 6,
            'Sunday' => 7,
        ];

        $schedules = $query
            ->orderBy('time_start')
            ->get()
            ->sortBy(fn ($s) => ($dayOrder[$s->day] ?? 99) * 100000 + (int) str_replace(':', '', substr((string) $s->time_start, 0, 5)))
            ->values();

        $grouped = $schedules->groupBy('day');
        $days = array_keys($dayOrder);
        $weekly = collect($days)->map(fn ($d) => [
            'day' => $d,
            'classes' => $grouped->get($d, collect())->values(),
        ]);
        $unique = $schedules->unique('subject_code');

        return $this->successResponse([
            'student' => [
                'id' => $user->id,
                'name' => $user->name,
                'student_id' => $user->student_id,
            ],
            'weekly_schedule' => $weekly,
            'summary' => [
                'total_subjects' => $unique->count(),
                'total_units' => $unique->sum('units'),
                'school_year' => '2025-2026',
                'semester' => '1st',
            ],
        ], 'Schedule retrieved.');
    }
}

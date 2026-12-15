<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StudentRequest;
use App\Http\Resources\Api\V1\StudentResource;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentController extends Controller
{
    /**
     * GET /api/v1/students?page=1&per_page=10&search=juan
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 10), 50));
        $search = $request->input('search');

        $students = Student::query()
            ->when($search, fn ($q) => $q->where(fn ($inner) => $inner
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('course', 'like', "%{$search}%")
                ->orWhere('student_number', 'like', "%{$search}%")
            ))
            // Tie-break on id so pages stay stable when created_at values match.
            ->latest()
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json(StudentResource::collection($students)->response()->getData(true));
    }

    /**
     * POST /api/v1/students
     */
    public function store(StudentRequest $request): JsonResponse
    {
        $student = Student::create($request->validated());

        return response()->json(['data' => new StudentResource($student)], 201);
    }

    /**
     * GET /api/v1/students/{student}
     */
    public function show(Student $student): JsonResponse
    {
        return response()->json(['data' => new StudentResource($student)]);
    }

    /**
     * PUT /api/v1/students/{student}
     */
    public function update(StudentRequest $request, Student $student): JsonResponse
    {
        $student->update($request->validated());

        return response()->json(['data' => new StudentResource($student->fresh())]);
    }

    /**
     * DELETE /api/v1/students/{student}
     */
    public function destroy(Student $student): JsonResponse
    {
        $student->delete();

        return response()->json(null, 204);
    }
}

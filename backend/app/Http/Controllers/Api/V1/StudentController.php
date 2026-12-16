<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StudentRequest;
use App\Http\Resources\Api\V1\StudentResource;
use App\Http\Traits\ApiResponseTrait;
use App\Models\Student;
use App\Support\SyntheticDemo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentController extends Controller
{
    use ApiResponseTrait;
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
        $data = $request->validated();
        if ($denied = $this->denyDemoNonSyntheticStudent($request, $data['email'] ?? null)) {
            return $denied;
        }

        $student = Student::create($data);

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
        $data = $request->validated();
        $email = $data['email'] ?? $student->email;
        if ($denied = $this->denyDemoNonSyntheticStudent($request, $email, $student->email)) {
            return $denied;
        }

        $student->update($data);

        return response()->json(['data' => new StudentResource($student->fresh())]);
    }

    /**
     * DELETE /api/v1/students/{student}
     */
    public function destroy(Request $request, Student $student): JsonResponse
    {
        if ($denied = $this->denyDemoNonSyntheticStudent($request, $student->email)) {
            return $denied;
        }

        $student->delete();

        return response()->json(null, 204);
    }

    /**
     * Synthetic demo actors may only create/update/delete @campusconnect.test students.
     */
    private function denyDemoNonSyntheticStudent(
        Request $request,
        ?string $email,
        ?string $existingEmail = null
    ): ?JsonResponse {
        $actor = $request->user();
        if (! SyntheticDemo::isDemoActor($actor)) {
            return null;
        }

        foreach ([$existingEmail, $email] as $candidate) {
            if ($candidate === null || $candidate === '') {
                continue;
            }
            if (! SyntheticDemo::isSyntheticEmail($candidate)) {
                return $this->errorResponse(
                    'Demo accounts may only manage synthetic @'.SyntheticDemo::EMAIL_DOMAIN.' student records.',
                    403
                );
            }
        }

        return null;
    }
}

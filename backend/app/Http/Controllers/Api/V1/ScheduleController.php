<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponseTrait;
use App\Http\Traits\AuthorizesStaffContent;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ScheduleController extends Controller
{
    use ApiResponseTrait;
    use AuthorizesStaffContent;

    private const DAY_ORDER = [
        'Monday' => 1,
        'Tuesday' => 2,
        'Wednesday' => 3,
        'Thursday' => 4,
        'Friday' => 5,
        'Saturday' => 6,
        'Sunday' => 7,
    ];

    public function index(Request $request): JsonResponse
    {
        return $this->successResponse(
            $this->buildWeeklyPayload($request->user()),
            'Schedule retrieved.'
        );
    }

    /**
     * Staff: view another user's weekly schedule (optional ?user_id=).
     */
    public function manage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $target = User::query()->findOrFail((int) $validated['user_id']);
        if ($denied = $this->authorizeDemoStaffTarget($request->user(), (int) $target->id)) {
            return $denied;
        }

        return $this->successResponse(
            $this->buildWeeklyPayload($target),
            'Managed schedule retrieved.'
        );
    }

    public function store(Request $request): JsonResponse
    {
        $this->normalizeIncomingTimes($request);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'subject_code' => ['required', 'string', 'max:50'],
            'subject_name' => ['required', 'string', 'max:255'],
            'instructor' => ['required', 'string', 'max:255'],
            'room' => ['required', 'string', 'max:100'],
            'day' => ['required', Rule::in(array_keys(self::DAY_ORDER))],
            'time_start' => ['required', 'date_format:H:i:s'],
            'time_end' => ['required', 'date_format:H:i:s', 'after:time_start'],
            'units' => ['nullable', 'integer', 'min:1', 'max:12'],
            'section' => ['nullable', 'string', 'max:50'],
            'type' => ['nullable', 'string', 'max:50'],
            'semester' => ['nullable', 'string', 'max:20'],
            'school_year' => ['nullable', 'string', 'max:20'],
        ]);

        if ($denied = $this->authorizeDemoStaffTarget($request->user(), (int) $validated['user_id'])) {
            return $denied;
        }

        $row = Schedule::create([
            ...$validated,
            'units' => $validated['units'] ?? 3,
            'section' => $validated['section'] ?? 'A',
            'type' => $validated['type'] ?? 'Lecture',
            'semester' => $validated['semester'] ?? '1st',
            'school_year' => $validated['school_year'] ?? '2025-2026',
        ]);

        return $this->createdResponse($row, 'Schedule entry created.');
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $row = Schedule::query()->find($id);
        if (! $row) {
            return $this->notFoundResponse('Schedule entry');
        }

        $this->normalizeIncomingTimes($request);

        $validated = $request->validate([
            'subject_code' => ['sometimes', 'string', 'max:50'],
            'subject_name' => ['sometimes', 'string', 'max:255'],
            'instructor' => ['sometimes', 'string', 'max:255'],
            'room' => ['sometimes', 'string', 'max:100'],
            'day' => ['sometimes', Rule::in(array_keys(self::DAY_ORDER))],
            'time_start' => ['sometimes', 'date_format:H:i:s'],
            'time_end' => ['sometimes', 'date_format:H:i:s', 'after:time_start'],
            'units' => ['sometimes', 'integer', 'min:1', 'max:12'],
            'section' => ['sometimes', 'string', 'max:50'],
            'type' => ['sometimes', 'string', 'max:50'],
            'semester' => ['sometimes', 'string', 'max:20'],
            'school_year' => ['sometimes', 'string', 'max:20'],
            'user_id' => ['sometimes', 'integer', 'exists:users,id'],
        ]);

        // When only one side is patched, compare against the stored counterpart.
        if (isset($validated['time_start']) xor isset($validated['time_end'])) {
            $start = $validated['time_start'] ?? $this->normalizeTimeValue((string) $row->time_start);
            $end = $validated['time_end'] ?? $this->normalizeTimeValue((string) $row->time_end);
            if ($end <= $start) {
                return $this->errorResponse('The time end must be a time after time start.', 422, [
                    'time_end' => ['The time end must be a time after time start.'],
                ]);
            }
        }

        $targetUserId = (int) ($validated['user_id'] ?? $row->user_id);
        if ($denied = $this->authorizeDemoStaffTarget($request->user(), $targetUserId)) {
            return $denied;
        }

        $row->update($validated);

        return $this->successResponse($row->fresh(), 'Schedule entry updated.');
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $row = Schedule::query()->find($id);
        if (! $row) {
            return $this->notFoundResponse('Schedule entry');
        }

        if ($denied = $this->authorizeDemoStaffTarget($request->user(), (int) $row->user_id)) {
            return $denied;
        }

        $code = $row->subject_code;
        $row->delete();

        return $this->successResponse(null, "Schedule entry \"{$code}\" deleted.");
    }

    private function buildWeeklyPayload(User $user): array
    {
        $query = Schedule::where('user_id', $user->id)->currentSemester();

        $schedules = $query
            ->orderBy('time_start')
            ->get()
            ->sortBy(fn ($s) => (self::DAY_ORDER[$s->day] ?? 99) * 100000 + (int) str_replace(':', '', substr((string) $s->time_start, 0, 5)))
            ->values();

        $grouped = $schedules->groupBy('day');
        $days = array_keys(self::DAY_ORDER);
        $weekly = collect($days)->map(fn ($d) => [
            'day' => $d,
            'classes' => $grouped->get($d, collect())->values(),
        ]);
        $unique = $schedules->unique('subject_code');

        return [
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
        ];
    }

    /**
     * Accept H:i or H:i:s (with or without leading zeros) and store as H:i:s.
     */
    private function normalizeIncomingTimes(Request $request): void
    {
        $merge = [];
        foreach (['time_start', 'time_end'] as $key) {
            if (! $request->filled($key)) {
                continue;
            }
            $normalized = $this->normalizeTimeValue((string) $request->input($key));
            if ($normalized !== null) {
                $merge[$key] = $normalized;
            }
        }
        if ($merge !== []) {
            $request->merge($merge);
        }
    }

    private function normalizeTimeValue(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $raw, $m) !== 1) {
            return null;
        }

        $hour = (int) $m[1];
        $minute = (int) $m[2];
        $second = isset($m[3]) ? (int) $m[3] : 0;

        if ($hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }

        return sprintf('%02d:%02d:%02d', $hour, $minute, $second);
    }
}

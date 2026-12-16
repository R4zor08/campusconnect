<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponseTrait;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AdminUserController extends Controller
{
    use ApiResponseTrait;

    public function index(Request $request): JsonResponse
    {
        $role = $request->query('role');
        $q = User::query()->orderBy('id');
        if (is_string($role) && in_array($role, ['student', 'faculty', 'admin'], true)) {
            $q->where('role', $role);
        }

        $users = $q->get()->map(fn (User $u) => $this->formatUser($u));

        return $this->successResponse(['users' => $users], 'Users retrieved.');
    }

    /**
     * Admin-only: create a faculty account with a temporary password.
     */
    public function storeFaculty(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'temporary_password' => ['nullable', 'string', Password::min(8)],
        ]);

        $temp = $validated['temporary_password'] ?? Str::password(12);

        $user = new User;
        $user->forceFill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $temp, // hashed cast
            'role' => 'faculty',
            'must_change_password' => true,
        ])->save();

        return $this->createdResponse(
            [
                'user' => $this->formatUser($user->fresh()),
                // One-time delivery to the creating admin only (not logged).
                'temporary_password' => $temp,
            ],
            'Faculty account created. Temporary password must be changed on first login.'
        );
    }

    /**
     * Admin-only: activate/deactivate is represented via must_change_password clear + ensure role.
     * Soft activation: ensure faculty/student accounts remain usable (tokens cleared when locking).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'role' => ['sometimes', Rule::in(['student', 'faculty', 'admin'])],
            'must_change_password' => ['sometimes', 'boolean'],
        ]);

        // Prevent last-admin demotion.
        if (isset($validated['role']) && $user->isAdmin() && $validated['role'] !== 'admin') {
            $adminCount = User::query()->where('role', 'admin')->count();
            if ($adminCount <= 1) {
                return $this->errorResponse('Cannot demote the last admin account.', 422);
            }
        }

        if (isset($validated['name'])) {
            $user->name = $validated['name'];
        }
        if (array_key_exists('must_change_password', $validated)) {
            $user->must_change_password = (bool) $validated['must_change_password'];
        }
        if (isset($validated['role'])) {
            $user->forceFill(['role' => $validated['role']]);
        }
        $user->save();

        return $this->successResponse(
            ['user' => $this->formatUser($user->fresh())],
            'User updated.'
        );
    }

    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'student_id' => $user->student_id,
            'role' => $user->role,
            'must_change_password' => (bool) $user->must_change_password,
            'created_at' => $user->created_at?->toDateTimeString(),
            'updated_at' => $user->updated_at?->toDateTimeString(),
        ];
    }
}

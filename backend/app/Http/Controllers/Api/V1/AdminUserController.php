<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponseTrait;
use App\Models\User;
use App\Support\SyntheticDemo;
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
        $search = trim((string) $request->query('search', ''));
        $active = $request->query('is_active');

        $q = User::query()->orderBy('id');

        if (is_string($role) && in_array($role, ['student', 'faculty', 'admin'], true)) {
            $q->where('role', $role);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $q->where(function ($inner) use ($like) {
                $inner->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('student_id', 'like', $like);
            });
        }

        if ($active !== null && $active !== '') {
            $q->where('is_active', filter_var($active, FILTER_VALIDATE_BOOLEAN));
        }

        $users = $q->get()->map(fn (User $u) => $this->formatUser($u));

        return $this->successResponse(['users' => $users], 'Users retrieved.');
    }

    /**
     * Admin-only: create a faculty account with a temporary password.
     * New faculty start inactive until an admin activates (approves) them,
     * unless `is_active=true` is explicitly passed.
     */
    public function storeFaculty(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'temporary_password' => ['nullable', 'string', Password::min(8)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $actor = $request->user();
        if (SyntheticDemo::isDemoActor($actor)
            && ! SyntheticDemo::isSyntheticEmail($validated['email'])
        ) {
            return $this->errorResponse(
                'Demo admin may only create synthetic @'.SyntheticDemo::EMAIL_DOMAIN.' faculty accounts.',
                403
            );
        }

        $temp = $validated['temporary_password'] ?? Str::password(12);
        // Default: pending approval (inactive) — admin activates via PATCH.
        $active = array_key_exists('is_active', $validated)
            ? (bool) $validated['is_active']
            : false;

        $user = new User;
        $user->forceFill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $temp, // hashed cast
            'role' => 'faculty',
            'must_change_password' => true,
            'is_active' => $active,
        ])->save();

        return $this->createdResponse(
            [
                'user' => $this->formatUser($user->fresh()),
                'temporary_password' => $temp,
            ],
            $active
                ? 'Faculty account created and activated. Temporary password must be changed on first login.'
                : 'Faculty account created pending approval. Activate to allow login.'
        );
    }

    /**
     * Admin-only: update profile fields, role, activation, and password-change flag.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'role' => ['sometimes', Rule::in(['student', 'faculty', 'admin'])],
            'must_change_password' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $actor = $request->user();
        if ($denied = SyntheticDemo::denyUnlessSyntheticTarget($actor, $user)) {
            return $this->errorResponse($denied, 403);
        }

        // Prevent last-admin demotion.
        if (isset($validated['role']) && $user->isAdmin() && $validated['role'] !== 'admin') {
            $adminCount = User::query()->where('role', 'admin')->count();
            if ($adminCount <= 1) {
                return $this->errorResponse('Cannot demote the last admin account.', 422);
            }
        }

        // Prevent deactivating the last active admin.
        if (array_key_exists('is_active', $validated)
            && $user->isAdmin()
            && $user->is_active
            && ! (bool) $validated['is_active']
        ) {
            $activeAdmins = User::query()->where('role', 'admin')->where('is_active', true)->count();
            if ($activeAdmins <= 1) {
                return $this->errorResponse('Cannot deactivate the last active admin.', 422);
            }
        }

        if (isset($validated['name'])) {
            $user->name = $validated['name'];
        }
        if (array_key_exists('must_change_password', $validated)) {
            $user->must_change_password = (bool) $validated['must_change_password'];
        }
        if (array_key_exists('is_active', $validated)) {
            $user->is_active = (bool) $validated['is_active'];
            if (! $user->is_active) {
                $user->tokens()->delete();
            }
        }
        if (isset($validated['role'])) {
            $user->forceFill(['role' => $validated['role']]);
        }
        $user->save();

        $msg = 'User updated.';
        if (array_key_exists('is_active', $validated)) {
            $msg = $user->is_active ? 'Account activated.' : 'Account deactivated.';
        }

        return $this->successResponse(
            ['user' => $this->formatUser($user->fresh())],
            $msg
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
            'is_active' => (bool) $user->is_active,
            'created_at' => $user->created_at?->toDateTimeString(),
            'updated_at' => $user->updated_at?->toDateTimeString(),
        ];
    }
}

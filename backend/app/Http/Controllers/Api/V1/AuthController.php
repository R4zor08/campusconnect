<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponseTrait;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    use ApiResponseTrait;

    public function register(Request $request): JsonResponse
    {
        // Reject role escalation attempts via modified payloads.
        if ($request->exists('role')) {
            return $this->errorResponse(
                'Role cannot be set during public registration.',
                422,
                ['role' => ['Public registration always creates a student account.']]
            );
        }

        // Step 1: Validate all incoming fields
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                'unique:users,email',
            ],
            'password' => ['required', 'confirmed', Password::min(8)],
            'student_id' => ['nullable', 'string', 'max:20'],
        ]);

        // Step 2: Public registration ALWAYS creates a student (role not mass-assignable).
        $user = new User;
        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'], // hashed cast
            'student_id' => $validated['student_id'] ?? null,
            'must_change_password' => false,
            'is_active' => true,
        ]);
        $user->forceFill(['role' => 'student'])->save();

        // Step 3: Create a Sanctum token for the new user
        $token = $user->createToken('campusconnect-mobile')->plainTextToken;

        // Step 4: Return 201 Created with user data + token
        return $this->createdResponse(
            [
                'user' => $this->formatUser($user),
                'token' => $token,
                'token_type' => 'Bearer',
            ],
            'Account created successfully. Welcome to CampusConnect!'
        );
    }

    public function login(Request $request): JsonResponse
    {
        // Step 1: Validate incoming credentials
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // Step 2: Find the user by email
        $user = User::where('email', $validated['email'])->first();

        // Step 3: Verify credentials
        // IMPORTANT: check $user is not null BEFORE calling Hash::check()
        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return $this->errorResponse(
                'Invalid credentials. Please check your email and password.',
                401
            );
        }

        if (! $user->is_active) {
            return $this->errorResponse(
                'This account is deactivated. Contact an administrator.',
                403
            );
        }

        // Step 4: Revoke all existing tokens (single-session enforcement)
        $user->tokens()->delete();

        // Step 5: Issue a new token
        $token = $user->createToken('campusconnect-mobile')->plainTextToken;

        // Step 6: Return success with user data and token
        return $this->successResponse(
            [
                'user' => $this->formatUser($user),
                'token' => $token,
                'token_type' => 'Bearer',
            ],
            "Login successful. Welcome back, {$user->name}!"
        );
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return $this->successResponse(
            null,
            'Logged out successfully. Your session has been ended.'
        );
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $count = $request->user()->tokens()->count();
        $request->user()->tokens()->delete();

        return $this->successResponse(
            null,
            "Logged out from {$count} device(s) successfully."
        );
    }

    public function me(Request $request): JsonResponse
    {
        return $this->successResponse(
            $this->formatUser($request->user()),
            'Profile retrieved successfully.'
        );
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($request->exists('role')) {
            return $this->errorResponse(
                'Role cannot be changed via profile update.',
                422,
                ['role' => ['Role changes require an authorized admin action.']]
            );
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'student_id' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);

        $user->update($validated);

        return $this->successResponse(
            $this->formatUser($user->fresh()),
            'Profile updated successfully.'
        );
    }

    public function changePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = $request->user();
        if (! Hash::check($validated['current_password'], $user->password)) {
            return $this->errorResponse(
                'Current password is incorrect.',
                422,
                ['current_password' => ['Current password is incorrect.']]
            );
        }

        $user->password = $validated['password'];
        $user->must_change_password = false;
        $user->save();
        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();

        return $this->successResponse(
            ['user' => $this->formatUser($user->fresh())],
            'Password updated successfully.'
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

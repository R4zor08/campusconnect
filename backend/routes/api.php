<?php

use App\Http\Controllers\Api\V1\AdminUserController;
use App\Http\Controllers\Api\V1\AnnouncementController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ChatbotController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ScheduleController;
use App\Http\Controllers\Api\V1\StudentController;
use App\Http\Middleware\EnsureIsAdmin;
use App\Http\Middleware\EnsureIsFaculty;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| CampusConnect API Routes — v1
|--------------------------------------------------------------------------
*/

Route::get('/v1/health', function () {
    $commit = (string) config('app.release_commit', '');

    return response()->json([
        'success' => true,
        'message' => 'CampusConnect API is running.',
        'version' => '1.0.0',
        'commit' => $commit !== '' ? substr($commit, 0, 7) : null,
        'timestamp' => now()->toDateTimeString(),
    ], 200);
});

// Readiness: confirms app can open the configured DB (no secrets in response).
Route::get('/v1/health/ready', function () {
    try {
        \Illuminate\Support\Facades\DB::connection()->getPdo();
        \Illuminate\Support\Facades\DB::select('select 1 as ok');

        return response()->json([
            'success' => true,
            'database' => 'ok',
            'timestamp' => now()->toDateTimeString(),
        ], 200);
    } catch (\Throwable $e) {
        report($e);
        $msg = $e->getMessage();
        $reason = 'unavailable';
        if (stripos($msg, 'getaddrinfo') !== false || stripos($msg, 'Name or service not known') !== false) {
            $reason = 'dns';
        } elseif (stripos($msg, 'Access denied') !== false) {
            $reason = 'auth';
        } elseif (stripos($msg, 'SSL') !== false || stripos($msg, 'TLS') !== false) {
            $reason = 'tls';
        } elseif (stripos($msg, 'packets out of order') !== false) {
            $reason = 'protocol';
        } elseif (stripos($msg, 'server has gone away') !== false || stripos($msg, '2006') !== false) {
            $reason = 'gone_away';
        } elseif (stripos($msg, 'Connection refused') !== false || stripos($msg, 'timed out') !== false || stripos($msg, '2002') !== false) {
            $reason = 'network';
        }

        $mysqlCode = null;
        if (preg_match('/\[(\d{4})\]/', $msg, $m)) {
            $mysqlCode = (int) $m[1];
        }
        // Safe diagnostic token only (no host/user/password fragments).
        $token = preg_replace('/\b(?:host|user|password|dbname|database)=[^\s;]+/i', '', $msg) ?? '';
        $token = preg_replace('/[^a-zA-Z0-9 _\[\]\.-]/', ' ', $token) ?? '';
        $token = trim(preg_replace('/\s+/', ' ', $token) ?? '');
        $token = substr($token, 0, 80);

        return response()->json([
            'success' => false,
            'database' => $reason,
            'mysql_code' => $mysqlCode,
            'error_class' => class_basename($e),
            'error_token' => $token !== '' ? $token : null,
            'timestamp' => now()->toDateTimeString(),
        ], 503);
    }
});

// Public routes (no token needed):
Route::prefix('v1/auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// Protected routes (token required):
Route::prefix('v1/auth')->middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/logout-all', [AuthController::class, 'logoutAll']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);
});

Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    // ── READ-ONLY (all authenticated users) ──────────────────────
    Route::get('/announcements', [AnnouncementController::class, 'index']);
    Route::get('/announcements/{id}', [AnnouncementController::class, 'show']);
    Route::get('/events', [EventController::class, 'index']);
    Route::get('/events/{id}', [EventController::class, 'show']);
    Route::post('/events/{id}/rsvp', [EventController::class, 'rsvp']);
    Route::delete('/events/{id}/rsvp', [EventController::class, 'cancelRsvp']);
    Route::get('/schedules', [ScheduleController::class, 'index']);
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::patch('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
    Route::get('/notifications/{id}', [NotificationController::class, 'show']);
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroy']);
    Route::post('/chatbot', [ChatbotController::class, 'chat']);
    Route::get('/chatbot/history', [ChatbotController::class, 'history']);

    // ── Students CRUD: faculty or admin only ─────────────────────
    Route::middleware(EnsureIsFaculty::class)->group(function () {
        Route::apiResource('students', StudentController::class);
    });

    // ── ADMIN ONLY (user management) ─────────────────────────────
    Route::middleware(EnsureIsAdmin::class)->group(function () {
        Route::get('/admin/users', [AdminUserController::class, 'index']);
        Route::post('/admin/faculty', [AdminUserController::class, 'storeFaculty']);
        Route::patch('/admin/users/{id}', [AdminUserController::class, 'update']);
    });

    // ── FACULTY OR ADMIN (content writes; ownership enforced in controllers) ──
    Route::middleware(EnsureIsFaculty::class)->group(function () {
        Route::post('/announcements', [AnnouncementController::class, 'store']);
        Route::put('/announcements/{id}', [AnnouncementController::class, 'update']);
        Route::delete('/announcements/{id}', [AnnouncementController::class, 'destroy']);
        Route::post('/events', [EventController::class, 'store']);
        Route::put('/events/{id}', [EventController::class, 'update']);
        Route::delete('/events/{id}', [EventController::class, 'destroy']);
        Route::get('/schedules/manage', [ScheduleController::class, 'manage']);
        Route::post('/schedules', [ScheduleController::class, 'store']);
        Route::put('/schedules/{id}', [ScheduleController::class, 'update']);
        Route::delete('/schedules/{id}', [ScheduleController::class, 'destroy']);
    });
});
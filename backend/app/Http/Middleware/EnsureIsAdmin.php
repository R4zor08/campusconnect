<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // user() returns null if not authenticated
        // isAdmin() checks $this->role === "admin"
        if (! $user || ! $user->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Administrator access required. You do not have permission to perform this action.',
            ], 403);
        }

        // User IS an admin — pass the request to the controller
        return $next($request);
    }
}

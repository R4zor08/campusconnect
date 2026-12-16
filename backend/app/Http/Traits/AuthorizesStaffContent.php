<?php

namespace App\Http\Traits;

use App\Models\User;
use Illuminate\Http\JsonResponse;

trait AuthorizesStaffContent
{
    /**
     * Admin may manage any record. Faculty may manage only their own (ownerId).
     * Students / others get 403.
     */
    protected function authorizeOwnerOrAdmin(?User $actor, int $ownerId): ?JsonResponse
    {
        if ($actor === null) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        if ($actor->isAdmin() || (int) $actor->id === $ownerId) {
            return null;
        }

        return $this->errorResponse('You are not authorized to modify this resource.', 403);
    }

    /**
     * Faculty or admin may manage schedule rows for students.
     */
    protected function authorizeStaff(?User $actor): ?JsonResponse
    {
        if ($actor === null) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        if ($actor->isStaff()) {
            return null;
        }

        return $this->errorResponse('Staff access required.', 403);
    }
}

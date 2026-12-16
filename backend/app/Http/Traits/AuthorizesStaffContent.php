<?php

namespace App\Http\Traits;

use App\Models\User;
use App\Support\SyntheticDemo;
use Illuminate\Http\JsonResponse;

trait AuthorizesStaffContent
{
    /**
     * Admin may manage any record. Faculty may manage only their own (ownerId).
     * Synthetic demo actors may only mutate content owned by other synthetic accounts.
     * Students / others get 403.
     */
    protected function authorizeOwnerOrAdmin(?User $actor, int $ownerId): ?JsonResponse
    {
        if ($actor === null) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $allowed = $actor->isAdmin() || (int) $actor->id === $ownerId;
        if (! $allowed) {
            return $this->errorResponse('You are not authorized to modify this resource.', 403);
        }

        if (SyntheticDemo::isDemoActor($actor)) {
            $owner = User::query()->find($ownerId);
            if ($denied = SyntheticDemo::denyUnlessSyntheticOwner($actor, $owner)) {
                return $this->errorResponse($denied, 403);
            }
        }

        return null;
    }

    /**
     * Faculty or admin may manage schedule rows for students.
     * Synthetic demo staff may only manage schedules for synthetic students.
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

    /**
     * Extra guard for schedule create/update/delete against a target student user id.
     */
    protected function authorizeDemoStaffTarget(?User $actor, int $targetUserId): ?JsonResponse
    {
        if (! SyntheticDemo::isDemoActor($actor)) {
            return null;
        }

        $target = User::query()->find($targetUserId);
        if ($denied = SyntheticDemo::denyUnlessSyntheticOwner($actor, $target)) {
            return $this->errorResponse($denied, 403);
        }

        return null;
    }
}

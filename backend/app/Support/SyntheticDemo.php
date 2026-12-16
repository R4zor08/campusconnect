<?php

namespace App\Support;

use App\Models\User;

/**
 * Synthetic demo identities use the @campusconnect.test domain only.
 * Demo admins may mutate that sandbox — never real university accounts/data.
 */
final class SyntheticDemo
{
    public const EMAIL_DOMAIN = 'campusconnect.test';

    public static function isSyntheticEmail(?string $email): bool
    {
        if ($email === null || $email === '') {
            return false;
        }

        $email = strtolower(trim($email));

        return str_ends_with($email, '@'.self::EMAIL_DOMAIN);
    }

    public static function isDemoActor(?User $user): bool
    {
        return $user !== null && self::isSyntheticEmail($user->email);
    }

    public static function denyUnlessSyntheticTarget(?User $actor, ?User $target): ?string
    {
        if (! self::isDemoActor($actor)) {
            return null;
        }

        if ($target === null || ! self::isSyntheticEmail($target->email)) {
            return 'Demo admin may only modify synthetic @'.self::EMAIL_DOMAIN.' accounts.';
        }

        return null;
    }

    public static function denyUnlessSyntheticOwner(?User $actor, ?User $owner): ?string
    {
        if (! self::isDemoActor($actor)) {
            return null;
        }

        if ($owner === null || ! self::isSyntheticEmail($owner->email)) {
            return 'Demo accounts may only modify synthetic demo data.';
        }

        return null;
    }
}

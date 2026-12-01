<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\URL;

/**
 * A signed link an admin hands to the account owner. It carries a fingerprint of the current
 * password hash, so it stops working as soon as the password changes: single use, no table.
 */
final class PasswordResetLink
{
    public const TTL_MINUTES = 60;

    public static function for(User $user): string
    {
        return URL::temporarySignedRoute('password.reset', now()->addMinutes(self::TTL_MINUTES), [
            'user' => $user->id,
            'v' => self::fingerprint($user),
        ]);
    }

    public static function fingerprint(User $user): string
    {
        return hash_hmac('sha256', $user->password, config('app.key'));
    }
}

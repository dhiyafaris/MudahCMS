<?php

namespace App\Support\Security;

use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * "Enter your password to continue" for someone already signed in. Wrong guesses are counted per
 * account and logged, so a stolen session cannot be used to guess the password.
 */
final class PasswordCheck
{
    public const MAX_WRONG = 5;

    private const LOCK_SECONDS = 900;

    /** Null when the password is right, otherwise the message to show. */
    public static function error(User $user, string $password): ?string
    {
        if ($password === '') {
            return __('cms.auth.invalid_credentials');
        }

        $key = 'mudah-password-check:'.$user->id;
        // Counted before checking, so guesses sent at the same moment cannot all slip through.
        $tries = RateLimiter::hit($key, self::LOCK_SECONDS);
        if ($tries > self::MAX_WRONG) {
            return __('cms.security.password_check_locked', ['minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))]);
        }

        if (Hash::check($password, (string) $user->password)) {
            RateLimiter::clear($key);

            return null;
        }

        SecurityLog::record('password_check_failed', 'warning', $user, $user->email, 'Wrong password while signed in (attempt '.$tries.'/'.self::MAX_WRONG.').');

        return __('cms.auth.invalid_credentials');
    }
}

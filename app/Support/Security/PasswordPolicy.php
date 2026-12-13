<?php

namespace App\Support\Security;

use Closure;

/**
 * One password rule for every place a password is set: at least 8 characters,
 * letters and numbers, and not one of the passwords attackers try first.
 */
final class PasswordPolicy
{
    private const COMMON = ['password1', 'password12', 'password123', 'passw0rd', 'qwerty123', 'admin123', 'admin1234', 'abcd1234', 'abc12345', 'letmein1', 'welcome1', 'iloveyou1', '1q2w3e4r', 'test1234'];

    public static function isWeak(string $password): bool
    {
        return strlen($password) < 8
            || ! preg_match('/\pL/u', $password)
            || ! preg_match('/\d/', $password)
            || in_array(strtolower($password), self::COMMON, true);
    }

    /** Validation rules for a new password field (add 'required' or 'nullable' yourself). */
    public static function rules(): array
    {
        return ['string', 'max:255', 'confirmed', function (string $attribute, mixed $value, Closure $fail): void {
            if (self::isWeak((string) $value)) {
                $fail(__('cms.security.password_too_weak'));
            }
        }];
    }
}

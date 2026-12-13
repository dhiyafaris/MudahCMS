<?php

namespace App\Support;

use App\Models\AiApiToken;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * Install-time safety: per-site APP_KEY, .env writes, the "installed" lock file,
 * and removal of the public demo accounts.
 */
final class Installer
{
    /** Marker left in .env by v1.1.x release ZIPs until their shared APP_KEY was replaced. */
    public const PENDING_KEY_FLAG = 'MUDAH_FRESH_KEY_PENDING';

    /** Seeded demo logins (password "password"), only meant for local development. */
    public const DEMO_EMAILS = ['admin@example.com', 'client@example.com'];

    private const WEAK_PASSWORDS = ['password', 'password1', 'password123', '12345678', '123456789', '1234567890', 'qwertyui', 'qwerty123', 'admin123', 'admin1234', 'abcd1234', 'iloveyou'];

    public static function envPath(): string
    {
        $configured = config('cms.env_path');

        return is_string($configured) && $configured !== '' ? $configured : base_path('.env');
    }

    /** Lock file that keeps the installer closed even when the database can't be read. */
    public static function lockPath(): ?string
    {
        $configured = config('cms.install_lock_path');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        // Tests reset the database between cases, so a shared real lock file would leak between them.
        return app()->runningUnitTests() ? null : storage_path('app/mudah-installed.lock');
    }

    public static function isLocked(): bool
    {
        $path = self::lockPath();

        return $path !== null && is_file($path);
    }

    public static function markInstalled(): void
    {
        $path = self::lockPath();
        if ($path === null || is_file($path)) {
            return;
        }

        try {
            File::ensureDirectoryExists(dirname($path));
            File::put($path, 'installed '.now()->toIso8601String()."\n");
        } catch (Throwable) {
            // Not fatal: the settings flag still marks the site installed.
        }
    }

    public static function newKey(): string
    {
        return 'base64:'.base64_encode(random_bytes(32));
    }

    /**
     * Make sure this site has its own APP_KEY. Returns false when none exists and
     * one can't be saved, so callers can refuse to run with no key.
     */
    public static function ensureAppKey(): bool
    {
        if (trim((string) config('app.key')) !== '') {
            return true;
        }

        $key = self::newKey();
        if (! self::writeEnv(['APP_KEY' => $key])) {
            return false;
        }

        config(['app.key' => $key]);

        return true;
    }

    /** True while .env still holds the shared key shipped inside a v1.1.x release ZIP. */
    public static function hasPendingReleaseKey(): bool
    {
        $path = self::envPath();
        if (! is_file($path)) {
            return false;
        }

        return (bool) preg_match('/^'.self::PENDING_KEY_FLAG.'=true\s*$/m', (string) @file_get_contents($path));
    }

    /**
     * Before setup, swap a shipped release key for a new one. Nothing is encrypted yet,
     * so no data needs re-encrypting. Returns false if the key couldn't be replaced.
     */
    public static function replacePendingReleaseKey(): bool
    {
        if (! self::hasPendingReleaseKey()) {
            return true;
        }

        $key = self::newKey();
        if (! self::writeEnv(['APP_KEY' => $key], [self::PENDING_KEY_FLAG])) {
            return false;
        }

        config(['app.key' => $key]);

        return true;
    }

    /**
     * Set or add KEY=value lines in .env and drop the listed keys.
     *
     * @param  array<string, string>  $values
     * @param  list<string>  $remove
     */
    public static function writeEnv(array $values, array $remove = []): bool
    {
        $path = self::envPath();

        // Never touch the developer's real .env from the test suite.
        if (app()->runningUnitTests() && $path === base_path('.env')) {
            return false;
        }

        if (! is_file($path) || ! is_writable($path)) {
            return false;
        }

        $contents = (string) File::get($path);

        foreach ($remove as $key) {
            $contents = preg_replace('/^'.preg_quote($key, '/').'=.*(\r?\n)?/m', '', $contents) ?? $contents;
        }

        foreach ($values as $key => $value) {
            $value = str_replace(["\r", "\n"], '', $value);
            $line = $key.'='.$value;
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
            if (preg_match($pattern, $contents)) {
                $contents = preg_replace_callback($pattern, fn () => $line, $contents) ?? $contents;
            } else {
                $contents = rtrim($contents, "\r\n")."\n".$line."\n";
            }
        }

        try {
            return File::put($path, $contents, true) !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /** Reduce a submitted site address to scheme://host[:port][/path] with no query or fragment. */
    public static function normalizeSiteUrl(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
            return null;
        }
        if (! preg_match('/^[a-z0-9.-]+$/i', $parts['host'])) {
            return null;
        }

        $normalized = strtolower($parts['scheme']).'://'.strtolower($parts['host']);
        if (isset($parts['port'])) {
            $normalized .= ':'.(int) $parts['port'];
        }
        $path = rtrim((string) ($parts['path'] ?? ''), '/');
        if ($path !== '' && ! preg_match('#^(/[A-Za-z0-9._~-]+)+$#', $path)) {
            return null;
        }

        return $normalized.$path;
    }

    public static function isWeakPassword(string $password): bool
    {
        $normalized = strtolower(trim($password));

        return strlen($password) < 8 || in_array($normalized, self::WEAK_PASSWORDS, true);
    }

    /**
     * Delete the seeded demo accounts if they still use the public "password".
     * Returns how many were removed.
     */
    public static function removeDemoAccounts(?int $keepUserId = null): int
    {
        $removed = 0;

        foreach (User::query()->whereIn('email', self::DEMO_EMAILS)->get() as $user) {
            if ($keepUserId !== null && $user->id === $keepUserId) {
                continue;
            }
            if (! Hash::check('password', (string) $user->password)) {
                continue;
            }

            AiApiToken::query()->where('user_id', $user->id)->delete();
            $user->delete();
            $removed++;
        }

        return $removed;
    }
}

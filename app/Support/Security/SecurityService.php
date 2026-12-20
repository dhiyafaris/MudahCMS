<?php

namespace App\Support\Security;

use App\Support\Cms;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Central Security & Hardening Helper:
 * - Custom Admin URL prefix resolution (with emergency .env override)
 * - Global 2FA enforcement policy
 * - Reserved path validation
 */
class SecurityService
{
    public const DEFAULT_ADMIN_PREFIX = 'admin';

    /**
     * Route prefixes that MUST NOT be used as a custom Admin URL.
     *
     * @var list<string>
     */
    public const RESERVED_PREFIXES = [
        'login', 'logout', 'install', 'news', 'go', 'api', 'up',
        'cms-forms', 'cms-shop', 'cms-api', 'cms-assets', 'theme-assets',
        'themes', 'addons', 'uploads', 'storage', 'vendor', 'public',
        // Folders the root .htaccess answers with 403: an admin path here could never be opened.
        'app', 'bootstrap', 'config', 'database', 'lang', 'resources', 'routes', 'tests',
        'artisan', 'sitemap', 'order', 'robots',
    ];

    /**
     * Resolve the active Admin Panel URL prefix (default: "admin").
     * Priority:
     * 1. Emergency `.env` override MUDAH_ADMIN_PATH (prevents accidental lockout)
     * 2. SQLite `security_admin_path` setting
     * 3. Default "admin"
     */
    public static function resolveAdminPrefix(): string
    {
        $envOverride = trim((string) env('MUDAH_ADMIN_PATH', ''));
        if ($envOverride !== '') {
            $cleanEnv = self::sanitizeAdminPrefix($envOverride);
            if ($cleanEnv !== null) {
                return $cleanEnv;
            }
        }

        try {
            if (! Schema::hasTable('settings')) {
                return self::DEFAULT_ADMIN_PREFIX;
            }

            $stored = (string) (DB::table('settings')->where('key', 'security_admin_path')->value('value') ?? '');
            if ($stored !== '') {
                $clean = self::sanitizeAdminPrefix($stored);
                if ($clean !== null) {
                    return $clean;
                }
            }
        } catch (Throwable) {
            return self::DEFAULT_ADMIN_PREFIX;
        }

        return self::DEFAULT_ADMIN_PREFIX;
    }

    /**
     * Validate and normalize a custom Admin URL prefix. Returns null if invalid or reserved.
     */
    public static function sanitizeAdminPrefix(string $raw): ?string
    {
        $slug = strtolower(trim($raw, " \t\n\r\0\x0B/"));
        if ($slug === '') {
            return self::DEFAULT_ADMIN_PREFIX;
        }

        if (! preg_match('/^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$/', $slug) && $slug !== 'admin') {
            return null;
        }

        if (in_array($slug, self::RESERVED_PREFIXES, true)) {
            return null;
        }

        return $slug;
    }

    public static function isTwoFactorRequired(): bool
    {
        try {
            if (! Schema::hasTable('settings') || ! Schema::hasColumn('users', 'two_factor_method')) {
                return false;
            }

            return Cms::setting('security_require_2fa', '0') === '1';
        } catch (Throwable) {
            return false;
        }
    }

    public static function hasTwoFactorSchema(): bool
    {
        try {
            return Schema::hasTable('users') && Schema::hasColumn('users', 'two_factor_method');
        } catch (Throwable) {
            return false;
        }
    }

    public static function bruteForceAlertsEnabled(): bool
    {
        try {
            return Cms::setting('security_alert_bruteforce', '1') !== '0';
        } catch (Throwable) {
            return true;
        }
    }
}

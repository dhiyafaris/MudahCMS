<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Re-uploading a theme or add-on that is already installed: the new version waits for the
 * Super Admin to confirm, the old one is kept, and "Restore previous version" puts it back.
 *
 * Only one previous version is kept per theme/add-on. Folders live in storage/app/private, which
 * is never web-served and never shipped in release ZIPs.
 */
class ExtensionReplacer
{
    private const SESSION_KEY = 'extension_replace_pending';

    /** Staged uploads nobody confirmed are cleaned up after a day. */
    private const STALE_SECONDS = 86400;

    public static function livePath(string $kind, string $slug): string
    {
        return ($kind === 'theme' ? ThemeManager::themesPath() : AddonManager::addonsPath()).'/'.$slug;
    }

    public static function exists(string $kind, string $slug): bool
    {
        return File::isDirectory(self::livePath($kind, $slug));
    }

    private static function backupPath(string $kind, string $slug): string
    {
        return storage_path("app/private/extension-backups/{$kind}/{$slug}");
    }

    /** Keeps an uploaded, already-scanned folder waiting for confirmation (replacing any earlier wait). */
    public static function hold(string $kind, string $slug, string $stagingDir, array $manifest): void
    {
        self::cancel($kind);
        self::forgetStale();
        session()->put(self::SESSION_KEY.'.'.$kind, [
            'slug' => $slug,
            'staging' => $stagingDir,
            'name' => (string) ($manifest['name'] ?? $slug),
            'version' => (string) ($manifest['version'] ?? ''),
            'installed_version' => self::version($kind, self::livePath($kind, $slug)),
        ]);
    }

    /**
     * The upload waiting for confirmation, with how its version compares: 'newer', 'same',
     * 'older' or 'unknown'.
     */
    public static function pending(string $kind): ?array
    {
        $pending = session(self::SESSION_KEY.'.'.$kind);
        if (! is_array($pending) || ! File::isDirectory((string) ($pending['staging'] ?? ''))) {
            return null;
        }

        $new = (string) $pending['version'];
        $old = (string) $pending['installed_version'];
        $pending['comparison'] = ($new === '' || $old === '' || ! self::isVersion($new) || ! self::isVersion($old))
            ? 'unknown'
            : ['older', 'same', 'newer'][version_compare($new, $old) + 1];

        return $pending;
    }

    /** Installs the waiting upload, keeping the installed version as the backup. Returns the slug. */
    public static function confirm(string $kind): string
    {
        $pending = self::pending($kind);
        if ($pending === null) {
            throw new RuntimeException(__('cms.studio.replace_expired'));
        }

        $slug = (string) $pending['slug'];
        if ($kind === 'theme' && ThemeManager::isBuiltIn($slug)) {
            throw new RuntimeException(__('cms.studio.built_in_read_only'));
        }
        $live = self::livePath($kind, $slug);
        $backup = self::backupPath($kind, $slug);

        File::deleteDirectory($backup);
        File::delete($backup.'.json');
        File::ensureDirectoryExists(dirname($backup), 0755);
        if (File::isDirectory($live) && ! File::moveDirectory($live, $backup)) {
            throw new RuntimeException(__('cms.studio.replace_failed'));
        }
        if (! File::moveDirectory((string) $pending['staging'], $live)) {
            // Put the old version straight back: the site never runs without it.
            File::moveDirectory($backup, $live);
            throw new RuntimeException(__('cms.studio.replace_failed'));
        }
        File::put($backup.'.json', json_encode(['version' => $pending['installed_version'], 'replaced_at' => now()->getTimestamp()]));

        session()->forget(self::SESSION_KEY.'.'.$kind);
        self::refresh($kind, $slug);

        return $slug;
    }

    public static function cancel(string $kind): void
    {
        $pending = session(self::SESSION_KEY.'.'.$kind);
        if (is_array($pending) && str_starts_with(str_replace('\\', '/', (string) ($pending['staging'] ?? '')), str_replace('\\', '/', storage_path('app/private/staging-')))) {
            File::deleteDirectory((string) $pending['staging']);
        }
        session()->forget(self::SESSION_KEY.'.'.$kind);
    }

    /** The kept previous version: ['version' => ..., 'replaced_at' => timestamp], or null. */
    public static function backup(string $kind, string $slug): ?array
    {
        $backup = self::backupPath($kind, $slug);
        if (! File::isDirectory($backup)) {
            return null;
        }
        $meta = json_decode((string) @file_get_contents($backup.'.json'), true);

        return is_array($meta) ? $meta : ['version' => '', 'replaced_at' => null];
    }

    /** Puts the previous version back. The version it replaces is removed (one step of undo). */
    public static function restore(string $kind, string $slug): void
    {
        if ($kind === 'theme' && ThemeManager::isBuiltIn($slug)) {
            throw new RuntimeException(__('cms.studio.built_in_read_only'));
        }
        $backup = self::backupPath($kind, $slug);
        if (! File::isDirectory($backup)) {
            throw new RuntimeException(__('cms.studio.restore_none'));
        }

        $live = self::livePath($kind, $slug);
        $aside = $live.'.replaced-'.uniqid();
        if (File::isDirectory($live) && ! File::moveDirectory($live, $aside)) {
            throw new RuntimeException(__('cms.studio.replace_failed'));
        }
        if (! File::moveDirectory($backup, $live)) {
            File::moveDirectory($aside, $live);
            throw new RuntimeException(__('cms.studio.replace_failed'));
        }
        File::deleteDirectory($aside);
        File::delete($backup.'.json');
        self::refresh($kind, $slug);
    }

    /** Called when a theme/add-on is deleted, so an old copy never comes back by surprise. */
    public static function forget(string $kind, string $slug): void
    {
        File::deleteDirectory(self::backupPath($kind, $slug));
        File::delete(self::backupPath($kind, $slug).'.json');
    }

    private static function refresh(string $kind, string $slug): void
    {
        if ($kind === 'theme') {
            // Start the public copy afresh, so files only the other version had don't linger.
            File::deleteDirectory(public_path('theme-assets/'.$slug));
            ThemeManager::syncAssetsToPublic($slug);
        } else {
            AddonManager::flushCache();
        }
    }

    private static function version(string $kind, string $dir): string
    {
        $manifest = json_decode((string) @file_get_contents($dir.'/'.($kind === 'theme' ? 'theme.json' : 'addon.json')), true);

        return is_array($manifest) ? (string) ($manifest['version'] ?? '') : '';
    }

    private static function isVersion(string $version): bool
    {
        return preg_match('/^\d+(\.\d+){0,3}$/', $version) === 1;
    }

    private static function forgetStale(): void
    {
        foreach (glob(storage_path('app/private/staging-*'), GLOB_ONLYDIR) ?: [] as $dir) {
            if (now()->getTimestamp() - (int) @filemtime($dir) > self::STALE_SECONDS) {
                File::deleteDirectory($dir);
            }
        }
    }
}

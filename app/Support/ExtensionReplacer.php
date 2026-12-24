<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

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

    /** Moves a checked upload in as a new theme or add-on. Nothing is left behind if that fails. */
    public static function install(string $kind, string $slug, string $stagingDir): void
    {
        $live = self::livePath($kind, $slug);
        if (! File::moveDirectory($stagingDir, $live)) {
            File::deleteDirectory($live);
            File::deleteDirectory($stagingDir);
            throw new RuntimeException(__('cms.studio.install_failed'));
        }
    }

    /**
     * Copies every file of $from over the ones in $to, or changes nothing: all files are written
     * next to the old ones first, so a full disk is noticed before anything is replaced.
     */
    public static function copyOver(string $from, string $to): bool
    {
        $isNew = ! File::isDirectory($to);
        $written = [];
        $replaced = [];

        try {
            foreach (File::allFiles($from, true) as $file) {
                $path = $to.'/'.str_replace('\\', '/', $file->getRelativePathname());
                File::ensureDirectoryExists(dirname($path));
                $written[$path] = $path.'.new';
                if (! File::copy($file->getPathname(), $path.'.new') || File::hash($path.'.new') !== File::hash($file->getPathname())) {
                    throw new RuntimeException("Could not write {$path}.");
                }
            }
            foreach ($written as $path => $new) {
                $replaced[$path] = File::isFile($path) ? File::get($path) : null;
                if (! File::move($new, $path)) {
                    throw new RuntimeException("Could not replace {$path}.");
                }
            }

            return true;
        } catch (Throwable $e) {
            report($e);
            File::delete(array_values($written));
            foreach ($replaced as $path => $old) {
                $old === null ? File::delete($path) : rescue(fn () => File::put($path, $old));
            }
            if ($isNew) {
                File::deleteDirectory($to);
            }

            return false;
        }
    }

    /**
     * One change at a time per theme or add-on. Keep the result in a variable: the lock ends when the
     * function that holds it returns, or the request dies. Waits a little for the other change first.
     *
     * @return resource
     */
    public static function lock(string $kind, string $slug, int $waitSeconds = 10)
    {
        $dir = storage_path('app/private/extension-locks');
        File::ensureDirectoryExists($dir);
        $handle = fopen($dir.'/'.sha1($kind.'/'.$slug).'.lock', 'c');
        $until = microtime(true) + $waitSeconds;
        while (! flock($handle, LOCK_EX | LOCK_NB)) {
            if (microtime(true) >= $until) {
                throw ValidationException::withMessages(['file' => __('cms.studio.busy')]);
            }
            usleep(100_000);
        }

        return $handle;
    }

    /** The whole file or nothing: written next to the old one, which it replaces only when complete. */
    public static function putFile(string $path, string $content): void
    {
        $new = $path.'.new';
        if (@file_put_contents($new, $content) !== strlen($content) || ! @rename($new, $path)) {
            File::delete($new);
            throw ValidationException::withMessages(['file' => __('cms.studio.file_save_failed')]);
        }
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
        $lock = self::lock($kind, $slug);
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
        $lock = self::lock($kind, $slug);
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

        return is_scalar($manifest['version'] ?? null) ? (string) $manifest['version'] : '';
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

<?php

namespace App\Support\Backup;

use App\Models\SecurityLog;
use App\Support\Cms;
use App\Support\LongTask;
use App\Support\TimedJob;
use App\Support\Trash;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Throwable;

use function Illuminate\Support\defer;

/**
 * SQLite backups kept on the server (storage/app/private/backups/saved, never web-served and
 * never packed into release ZIPs), the daily automatic backup, and restore.
 */
final class BackupManager
{
    /** Automatic backups kept; older ones are deleted. */
    public const KEEP_AUTO = 7;

    /** "Save backup now" copies kept. */
    public const KEEP_MANUAL = 10;

    /** Safety copies made right before a restore. */
    public const KEEP_SAFETY = 3;

    /** Restored files may not be larger than this. */
    public const MAX_RESTORE_BYTES = 200 * 1024 * 1024;

    /** Tables a Mudah CMS database must have to be restored. */
    private const REQUIRED_TABLES = ['users', 'settings', 'pages', 'migrations'];

    /** Ending of a copy still being written. */
    public const PART = '.part';

    /** Locked copies the owner put in the folder, for hosts that don't take large uploads. */
    private const LOCKED_PATTERN = '/^[a-z0-9][a-z0-9 ._()-]{0,150}\.locked$/iD';

    private const NAME_PATTERN = '/^cms-(auto|manual|safety)-\d{4}-\d{2}-\d{2}-\d{6}(-\d+)?\.sqlite$/';

    public static function databasePath(): ?string
    {
        if (config('database.default') !== 'sqlite') {
            return null;
        }

        $path = (string) config('database.connections.sqlite.database', database_path('database.sqlite'));

        return $path === '' || $path === ':memory:' ? null : $path;
    }

    public static function available(): bool
    {
        $path = self::databasePath();

        return $path !== null && File::isFile($path);
    }

    public static function directory(): string
    {
        return self::workFolder().'/saved';
    }

    /** Where downloads and uploaded backups wait for a moment. Nothing in it is kept. */
    public static function workFolder(): string
    {
        return storage_path('app/private/backups');
    }

    /** A consistent copy of the live database at $target (VACUUM INTO, or a file copy on old SQLite). */
    public static function snapshotTo(string $target): void
    {
        $source = self::databasePath();
        if ($source === null || ! File::isFile($source)) {
            throw new RuntimeException('SQLite database file not found.');
        }

        // Written under another name and checked first: a full disk leaves half a copy, which must
        // never pass for a backup or push a good one out.
        $part = $target.self::PART;
        try {
            File::ensureDirectoryExists(dirname($target), 0755);
            try {
                DB::statement('VACUUM INTO '.DB::getPdo()->quote($part));
            } catch (Throwable) {
                File::delete($part);
                File::copy($source, $part);
            }
            if (! self::isHealthy($part) || ! File::move($part, $target)) {
                throw new RuntimeException('The database copy is incomplete.');
            }
        } catch (Throwable $e) {
            File::delete($part);
            report($e);
            throw new RuntimeException(__('cms.system.backup_failed'), 0, $e);
        }
    }

    private static function isHealthy(string $path): bool
    {
        $pdo = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

        return File::size($path) > 0 && $pdo->query('PRAGMA quick_check')->fetchColumn() === 'ok';
    }

    /** Save a backup on the server and trim old ones, but never $keepName. Returns the file name. */
    public static function create(string $kind, ?string $keepName = null): string
    {
        if (! in_array($kind, ['auto', 'manual', 'safety'], true)) {
            throw new RuntimeException('Unknown backup kind.');
        }

        $base = 'cms-'.$kind.'-'.Cms::localNow()->format('Y-m-d-His');
        $name = $base.'.sqlite';
        for ($i = 2; File::exists(self::directory().'/'.$name); $i++) {
            $name = $base.'-'.$i.'.sqlite';
        }

        // A copy needs about the database's size in free space; a full disk mid-copy would leave a
        // broken backup and could stop the site writing at all.
        $source = self::databasePath();
        if ($source !== null && File::isFile($source)) {
            self::requireSpace((int) (File::size($source) * 1.2));
        }

        self::snapshotTo(self::directory().'/'.$name);
        self::rotate($keepName);
        if (Cms::setting('backup_auto_failed_at', '') !== '') {
            Cms::setSetting('backup_auto_failed_at', '', 'technical');
        }

        return $name;
    }

    /** Stops before writing when the disk has no room for this many bytes and a little to spare. */
    public static function requireSpace(int $bytes): void
    {
        File::ensureDirectoryExists(self::directory(), 0755);
        $free = function_exists('disk_free_space') ? @disk_free_space(self::directory()) : false;
        if ($free !== false && $free < $bytes + 20 * 1024 * 1024) {
            throw new RuntimeException(__('cms.system.backup_no_space'));
        }
    }

    /** Deletes what a backup left behind when the host stopped it part-way. Saved backups stay. */
    public static function clearLeftovers(): void
    {
        $files = [...(glob(self::directory().'/*'.self::PART) ?: []), ...(glob(self::workFolder().'/*') ?: [])];
        foreach (array_filter($files, 'is_file') as $file) {
            if (time() - (int) @filemtime($file) > 3600) {
                File::delete($file);
            }
        }
    }

    /**
     * @return list<array{name: string, kind: string, size: int, time: int}>
     */
    public static function list(): array
    {
        // Made here so the owner finds the folder in cPanel, also on a new site.
        if (! File::isDirectory(self::directory()) && ! File::makeDirectory(self::directory(), 0755, true, true)) {
            return [];
        }

        $items = [];
        foreach (File::files(self::directory()) as $file) {
            $name = $file->getFilename();
            $kind = preg_match(self::NAME_PATTERN, $name, $m) === 1 ? $m[1] : (self::isLockedName($name) ? 'locked' : null);
            if ($kind !== null) {
                $items[] = ['name' => $name, 'kind' => $kind, 'size' => (int) $file->getSize(), 'time' => (int) $file->getMTime()];
            }
        }
        usort($items, fn ($a, $b) => [$b['time'], $b['name']] <=> [$a['time'], $a['name']]);

        return $items;
    }

    /** Full path of a saved backup, or null for anything that isn't one (no paths from requests). */
    public static function path(string $name): ?string
    {
        if (preg_match(self::NAME_PATTERN, $name) !== 1 && ! self::isLockedName($name)) {
            return null;
        }
        $path = self::directory().'/'.$name;

        return File::isFile($path) ? $path : null;
    }

    public static function isLockedName(string $name): bool
    {
        return preg_match(self::LOCKED_PATTERN, $name) === 1;
    }

    public static function autoEnabled(): bool
    {
        return Cms::setting('backup_auto', '0') === '1';
    }

    /** From ordinary page views, after the page was sent: a site nobody signs in to still gets its backups. */
    public static function runFromVisit(): void
    {
        if (self::autoEnabled() && LongTask::canRunAfterPage() && TimedJob::claim('backup_auto_next_look', 3600)) {
            self::runDailyIfDue(afterPage: false);
        }
    }

    /**
     * The daily automatic backup without cron: called on admin visits (and by the scheduler when a
     * cPanel cron runs it). Waits until the page was sent unless that already happened. At most once a day.
     */
    public static function runDailyIfDue(bool $afterPage = true): void
    {
        if (! self::autoEnabled() || ! self::available()) {
            return;
        }

        $latest = collect(self::list())->firstWhere('kind', 'auto');
        if ($latest && $latest['time'] > now()->subHours(23)->timestamp) {
            return;
        }

        if (! Cache::add('cms:auto-backup-running', true, now()->addMinutes(10))) {
            return;
        }

        $backup = function () {
            try {
                $name = self::create('auto');
                SecurityLog::record('backup_auto', 'info', null, null, "Automatic backup saved ({$name}).");
            } catch (Throwable $e) {
                Log::error('Mudah CMS automatic backup failed: '.$e->getMessage());
                // Shown in System & Backup until a backup works again.
                rescue(fn () => Cms::setSetting('backup_auto_failed_at', now()->toIso8601String(), 'technical'));
            } finally {
                Cache::forget('cms:auto-backup-running');
            }
        };
        $afterPage ? defer($backup) : $backup();
    }

    /**
     * Checks that a file is a healthy Mudah CMS SQLite database. Returns an error message, or null.
     */
    public static function inspect(string $path, bool $uploaded = false): ?string
    {
        // The size cap is for uploads. A backup this site saved itself is restored whatever its
        // size, or a large site could make backups it can never put back.
        if (! File::isFile($path) || File::size($path) === 0 || ($uploaded && File::size($path) > self::MAX_RESTORE_BYTES)) {
            return __('cms.system.restore_bad_file');
        }

        $handle = fopen($path, 'rb');
        $header = $handle ? (string) fread($handle, 16) : '';
        if ($handle) {
            fclose($handle);
        }
        if ($header !== "SQLite format 3\0") {
            return __('cms.system.restore_bad_file');
        }

        try {
            $pdo = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $check = (string) $pdo->query('PRAGMA quick_check')->fetchColumn();
            $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
            $admins = in_array('users', $tables, true)
                ? (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin' AND is_active = 1")->fetchColumn()
                : 0;
            $secrets = $admins > 0 && in_array('two_factor_secret', array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_ASSOC), 'name'), true)
                ? $pdo->query("SELECT two_factor_secret FROM users WHERE is_active = 1 AND two_factor_secret IS NOT NULL AND two_factor_secret != ''")->fetchAll(PDO::FETCH_COLUMN)
                : [];
            $pdo = null;
        } catch (Throwable) {
            return __('cms.system.restore_bad_file');
        }

        if ($check !== 'ok') {
            return __('cms.system.restore_damaged');
        }
        if (array_diff(self::REQUIRED_TABLES, $tables) !== []) {
            return __('cms.system.restore_not_cms');
        }
        if ($admins === 0) {
            return __('cms.system.restore_no_admin');
        }
        // A backup from before "cms:rotate-key" (or from another site) holds 2FA secrets this site's
        // key can't read: restoring it would lock every 2FA user out.
        foreach ($secrets as $secret) {
            try {
                Crypt::decryptString((string) $secret);
            } catch (Throwable) {
                return __('cms.system.restore_wrong_key');
            }
        }

        return null;
    }

    /**
     * Replace the live database with $source (already inspected). A safety backup is saved first;
     * database updates run afterwards so an older backup gets this version's tables.
     * Returns the safety backup's name.
     */
    public static function restore(string $source): string
    {
        $target = self::databasePath();
        if ($target === null || ! File::isFile($target)) {
            throw new RuntimeException('SQLite database file not found.');
        }

        // The backup being restored can be the oldest one, which this new copy would push out.
        $safety = self::create('safety', basename($source));
        try {
            self::replaceLiveDatabase($source, Trash::startOver(...));
        } catch (RuntimeException $e) {
            report($e);
            throw new RuntimeException(__('cms.system.restore_failed'), 0, $e);
        }

        try {
            Artisan::call('migrate', ['--force' => true]);
            // Logins saved inside the backup must not come back to life: everyone signs in again,
            // and "remember me" cookies from the backup stop working.
            if (DB::getSchemaBuilder()->hasTable('sessions')) {
                DB::table('sessions')->delete();
            }
            DB::table('users')->update(['remember_token' => null]);
            // Nor may "busy" marks: a copy sent to Dropbox was made while its own sending was going on.
            if (DB::getSchemaBuilder()->hasTable('cache_locks')) {
                DB::table('cache_locks')->delete();
            }
            Cms::flushMemoryCache();
            Cache::flush();
        } catch (Throwable $e) {
            report($e);
            self::putBack($safety);
            throw new RuntimeException(__('cms.system.restore_undone'), 0, $e);
        }

        return $safety;
    }

    /**
     * Puts a copy of $source in place of the live database file with one atomic rename, so the
     * live file is never half written. Throws (and changes nothing) when the file is in use.
     *
     * @param  (callable(string): void)|null  $prepare  changes the copy before it goes live
     */
    public static function replaceLiveDatabase(string $source, ?callable $prepare = null): void
    {
        $target = self::databasePath();
        if ($target === null || ! File::isFile($target)) {
            throw new RuntimeException('SQLite database file not found.');
        }

        // Copy next to the live file first, so the swap itself is one rename on the same disk.
        $staging = dirname($target).'/.restore-'.Str::random(12).'.sqlite';
        if (! @copy($source, $staging) || filesize($staging) !== filesize($source)) {
            // A full disk leaves half a copy, which must never become the live database.
            File::delete($staging);
            throw new RuntimeException('The database could not be copied. Check the free disk space. Nothing was changed.');
        }
        if ($prepare) {
            try {
                $prepare($staging);
            } catch (Throwable $e) {
                File::delete($staging);
                throw new RuntimeException('The backup could not be prepared. Nothing was changed.', 0, $e);
            }
        }

        DB::disconnect();
        // The live database's side files belong to it: set them aside (not deleted) so a failed
        // swap can give them back and the live database stays exactly as it was.
        $aside = [];
        foreach (['-wal', '-shm', '-journal'] as $suffix) {
            if (File::exists($target.$suffix) && @rename($target.$suffix, $staging.$suffix.'-live')) {
                $aside[$target.$suffix] = $staging.$suffix.'-live';
            }
        }
        // Windows refuses the rename while another process has the file open, so try a few times;
        // never fall back to copying over the live file, which could leave it half written.
        $swapped = false;
        for ($try = 0; $try < 5 && ! $swapped; $try++) {
            $swapped = @rename($staging, $target);
            if (! $swapped) {
                usleep(200_000);
            }
        }
        if (! $swapped) {
            foreach ($aside as $original => $moved) {
                @rename($moved, $original);
            }
            DB::reconnect();
            File::delete($staging);
            throw new RuntimeException('The database file is in use and could not be replaced. Nothing was changed.');
        }
        foreach ($aside as $moved) {
            File::delete($moved);
        }
        DB::reconnect();
    }

    /** The restored database could not be brought up to date: return to the one from just before. */
    private static function putBack(string $safety): void
    {
        try {
            self::replaceLiveDatabase(self::directory().'/'.$safety);
        } catch (Throwable $e) {
            report($e);
            throw new RuntimeException(__('cms.system.restore_stuck', ['name' => $safety]), 0, $e);
        } finally {
            Cms::flushMemoryCache();
        }
    }

    private static function rotate(?string $keepName): void
    {
        self::clearLeftovers();
        foreach (['auto' => self::KEEP_AUTO, 'manual' => self::KEEP_MANUAL, 'safety' => self::KEEP_SAFETY] as $kind => $keep) {
            $old = array_slice(array_values(array_filter(self::list(), fn ($b) => $b['kind'] === $kind)), $keep);
            foreach ($old as $backup) {
                if ($backup['name'] !== $keepName) {
                    File::delete(self::directory().'/'.$backup['name']);
                }
            }
        }
    }
}

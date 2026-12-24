<?php

namespace App\Support\Update;

use App\Support\Backup\BackupManager;
use App\Support\Cms;
use App\Support\ExtensionReplacer;
use App\Support\ExtensionSlug;
use App\Support\ThemeManager;
use Closure;
use FilesystemIterator;
use Illuminate\Foundation\Console\DownCommand;
use Illuminate\Foundation\Console\UpCommand;
use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\HttpFoundation\Cookie;
use Throwable;
use ZipArchive;

/**
 * One-click update, in small steps the admin page drives one request at a time, so slow
 * shared hosting never times out and the live site keeps running until the very end:
 *
 *   start   download the upgrade ZIP and its signature, check both           -> ready
 *   stage   unpack into a side folder, a batch per request (live site untouched) -> staged
 *   swap    copy the database, "Updating" page on, move old files aside and new
 *           files in (renames, a second or two), then check the site starts      -> swapped
 *   finish  (already the new version) run database updates, check the site      -> done
 *
 * Any failure puts the old files and database back and takes the "Updating" page down.
 * The old files and database are kept afterwards, so "Undo last update" can go back.
 *
 * NOTE for future versions: finish() runs on the NEW code with the state the OLD code wrote,
 * so the state file layout and the status names must stay compatible.
 */
class Updater
{
    public const BACKUP_VALID_SECONDS = 1800;

    private const BATCH = 400;

    /** Replaces the loopback site check in tests. Receives the path to check and returns true when the site answered. */
    public ?Closure $healthCheck = null;

    /** Tests turn off Laravel's maintenance mode so the test app itself is never taken down. */
    public bool $useMaintenanceMode = true;

    private string $root;

    private string $work;

    public function __construct(?string $root = null, ?string $work = null)
    {
        $this->root = rtrim(str_replace('\\', '/', $root ?? base_path()), '/');
        $this->work = rtrim(str_replace('\\', '/', $work ?? storage_path('app/private/update')), '/');
    }

    // ---------------------------------------------------------------- state

    public function state(): array
    {
        return UpdateJournal::readJson($this->work.'/state.json') ?: ['status' => 'idle'];
    }

    private function save(array $state): array
    {
        File::ensureDirectoryExists($this->work, 0755);
        UpdateJournal::writeJson($this->work.'/state.json', $state);

        return $state;
    }

    /** Called when a full backup has been sent to this admin's browser. */
    public function recordBackup(int $userId): void
    {
        $state = $this->state();
        $state['backup_at'] = now()->getTimestamp();
        $state['backup_user'] = $userId;
        $this->save($state);
    }

    public function backupFresh(int $userId): bool
    {
        $state = $this->state();

        return (int) ($state['backup_user'] ?? 0) === $userId
            && now()->getTimestamp() - (int) ($state['backup_at'] ?? 0) <= self::BACKUP_VALID_SECONDS;
    }

    public function busy(): bool
    {
        return in_array($this->state()['status'] ?? 'idle', ['ready', 'staging', 'staged', 'swapping', 'swapped'], true);
    }

    public function canUndo(): bool
    {
        return (($this->state()['status'] ?? '') === 'done' && is_file($this->work.'/rollback/moved.json'))
            || $this->restorePending();
    }

    /**
     * A failed update, or an Undo, that could not put back every old file or the database (or that
     * the host stopped part-way): undo() tries again. The status of an unfinished Undo stays 'done',
     * the only one an older version allows Undo from, as its code may already be back.
     */
    public function restorePending(): bool
    {
        $state = $this->state();

        return in_array($state['status'] ?? '', ['failed', 'done'], true) && ! empty($state['restore_pending']) && is_dir($this->work.'/rollback');
    }

    /**
     * Undo closes the site while it works. If the host stops it part-way, whoever opened the page
     * with the Undo button can still get in with this secret and press it again.
     */
    public function undoSecret(): string
    {
        $state = $this->state();
        if (empty($state['undo_secret'])) {
            $state['undo_secret'] = Str::random(40);
            $this->save($state);
        }

        return (string) $state['undo_secret'];
    }

    // ---------------------------------------------------------------- checks

    /**
     * Problems that make a one-click update unsafe on this server. Empty when it can go ahead.
     *
     * @return list<string>
     */
    public function preflight(int $downloadBytes, bool $checkLoopback = true): array
    {
        $problems = [];
        if (! class_exists(ZipArchive::class)) {
            $problems[] = __('cms.update.need_zip');
        }
        if (! UpdatePackage::signingReady()) {
            $problems[] = __('cms.update.need_signing');
        }
        if (! BackupManager::available()) {
            $problems[] = __('cms.update.need_database');
        }
        foreach (['', 'app', 'bootstrap/cache', 'config', 'public', 'resources', 'routes', 'vendor'] as $dir) {
            if (! $this->canWriteIn($this->root.($dir === '' ? '' : '/'.$dir))) {
                $problems[] = __('cms.update.need_write', ['folder' => $dir === '' ? '/' : $dir]);

                break;
            }
        }
        if ($downloadBytes > 0 && function_exists('disk_free_space')) {
            $free = @disk_free_space($this->root);
            if (is_float($free) && $free < $downloadBytes * 8) {
                $problems[] = __('cms.update.need_space', ['mb' => (int) ceil($downloadBytes * 8 / 1048576)]);
            }
        }
        if ($checkLoopback && $problems === [] && ! $this->siteAnswers('/up')) {
            $problems[] = __('cms.update.need_loopback');
        }

        return $problems;
    }

    private function canWriteIn(string $dir): bool
    {
        if (! is_dir($dir)) {
            return false;
        }
        $probe = $dir.'/.mudah-write-test-'.Str::random(8);
        $ok = @file_put_contents($probe, 'x') !== false;
        @unlink($probe);

        return $ok;
    }

    /** Asks the site itself for $path, passing the "Updating" page with the bypass cookie when it is up. */
    private function siteAnswers(string $path): bool
    {
        if ($this->healthCheck !== null) {
            return (bool) ($this->healthCheck)($path);
        }

        try {
            $request = Http::timeout(20)->withoutRedirecting()->withHeaders(['User-Agent' => 'MudahCMS-Updater']);
            $secret = (string) ($this->state()['secret'] ?? '');
            if ($secret !== '') {
                $request = $request->withCookies(
                    ['laravel_maintenance' => MaintenanceModeBypassCookie::create($secret)->getValue()],
                    (string) parse_url(url('/'), PHP_URL_HOST)
                );
            }
            $response = $request->get(url($path));
            $status = $response->status();
            if ($status >= 200 && $status < 300) {
                return true;
            }
            // A redirect is no proof the new code runs (a CDN or an http->https rule answers it
            // without PHP). The health page must answer itself; the home page may only redirect
            // within the site, and never to the installer.
            if ($path === '/up' || $status < 300 || $status >= 400) {
                return false;
            }
            $location = (string) $response->header('Location');
            // "www." and the bare domain count as the same site (a common host redirect rule).
            $bare = fn ($h) => is_string($h) ? preg_replace('/^www\./i', '', strtolower($h)) : null;
            $host = $bare(parse_url($location, PHP_URL_HOST));

            return ($host === null || $host === $bare(parse_url(url('/'), PHP_URL_HOST)))
                && ! str_contains((string) parse_url($location, PHP_URL_PATH), '/install');
        } catch (Throwable) {
            return false;
        }
    }

    // ---------------------------------------------------------------- steps

    /** Downloads and checks the release. Leaves the live site untouched. */
    public function start(array $release, int $userId): void
    {
        $lock = $this->lock();
        if ($lock === null) {
            throw new RuntimeException(__('cms.update.already_running'));
        }

        try {
            if ($this->busy()) {
                throw new RuntimeException(__('cms.update.already_running'));
            }
            // The undo copy may be the only place the old files still exist.
            if ($this->restorePending()) {
                throw new RuntimeException(__('cms.update.retry_first'));
            }
            if (! $this->backupFresh($userId)) {
                throw new RuntimeException(__('cms.update.backup_first'));
            }
            if (empty($release['sig_url'])) {
                throw new RuntimeException(__('cms.update.unsigned'));
            }

            $state = $this->state();
            $zipPath = $this->work.'/package.zip';
            $this->download((string) $release['zip_url'], $zipPath);
            $signature = Http::timeout(30)->withHeaders(['User-Agent' => 'MudahCMS-Updater'])->get((string) $release['sig_url']);
            if (! $signature->successful() || ! UpdatePackage::verifySignature($zipPath, $signature->body())) {
                File::delete($zipPath);
                throw new RuntimeException(__('cms.update.bad_signature'));
            }

            $this->prepare($zipPath, (string) $release['version'], $userId, $state);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Checks an already-verified ZIP and gets ready to unpack it. Split out so tests can skip the download. */
    public function prepare(string $zipPath, string $version, int $userId, ?array $state = null): void
    {
        try {
            $files = UpdatePackage::inspect($zipPath, $version);
        } catch (RuntimeException $e) {
            File::delete($zipPath);
            throw $e;
        }

        // The new version is downloaded and checked: only now does it replace the previous
        // update's undo copy, so a failed download leaves that Undo working. The list goes first:
        // without it Undo is not offered, so a copy the host stopped deleting half-way is never used.
        $list = $this->work.'/rollback/moved.json';
        if (! is_file($list) || @unlink($list)) {
            File::deleteDirectory($this->work.'/rollback');
            File::deleteDirectory($this->work.'/staging');
        }
        if (is_dir($this->work.'/rollback') || is_dir($this->work.'/staging')) {
            File::delete($zipPath);
            // Undo puts back every file it finds in there, so it must never hold older ones.
            throw new RuntimeException(__('cms.update.need_write', ['folder' => 'storage/app/private/update']));
        }
        File::put($this->work.'/files.json', json_encode($files));

        $state ??= $this->state();
        $this->save([
            'status' => 'ready',
            'from' => (string) config('cms.version'),
            'to' => $version,
            'user' => $userId,
            'zip' => $zipPath,
            // Made now, not at the swap: every step's answer then gives this browser the cookie
            // that gets it past the "Updating" page, even if the swap's own answer is lost.
            'secret' => Str::random(40),
            'staged' => 0,
            'total' => count($files),
            'started_at' => now()->getTimestamp(),
            'backup_at' => $state['backup_at'] ?? null,
            'backup_user' => $state['backup_user'] ?? null,
        ]);
    }

    private function download(string $url, string $target): void
    {
        File::delete($target);
        try {
            $response = Http::timeout(180)
                ->withHeaders(['User-Agent' => 'MudahCMS-Updater'])
                ->withOptions(['sink' => $target])
                ->get($url);
        } catch (Throwable) {
            File::delete($target);
            throw new RuntimeException(__('cms.update.download_failed'));
        }
        if (! $response->successful() || ! is_file($target) || filesize($target) < 1024) {
            File::delete($target);
            throw new RuntimeException(__('cms.update.download_failed'));
        }
    }

    /**
     * Runs the next step. Returns the new state; on failure the site is put back first and the
     * state says 'failed' with the reason.
     */
    public function step(): array
    {
        // One step at a time: a retried request waits its turn instead of swapping files twice.
        $lock = $this->lock();
        if ($lock === null) {
            return $this->state();
        }

        try {
            $state = $this->state();
            // Finished, failed or idle: report it, never treat it as a failure (that would undo a good update).
            if (! in_array($state['status'] ?? 'idle', ['ready', 'staging', 'staged', 'swapping', 'swapped'], true)) {
                return $state;
            }

            try {
                return match ($state['status']) {
                    'ready', 'staging' => $this->stage($state),
                    'staged' => $this->swap($state),
                    // The swap request died part-way (host time limit, killed process): never swap
                    // again over half-moved files; the journal says what to put back.
                    'swapping' => $this->fail(__('cms.update.interrupted')),
                    'swapped' => $this->finish($state),
                };
            } catch (Throwable $e) {
                return $this->fail($e->getMessage());
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return resource|null A held lock, or null when another request is running a step. */
    private function lock()
    {
        File::ensureDirectoryExists($this->work, 0755);
        $handle = fopen($this->work.'/step.lock', 'c');
        if ($handle === false) {
            throw new RuntimeException(__('cms.update.already_running'));
        }
        if (! flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return null;
        }

        return $handle;
    }

    private function stage(array $state): array
    {
        $files = $this->files();
        $from = (int) ($state['staged'] ?? 0);
        $batch = array_slice($files, $from, self::BATCH);

        $zip = new ZipArchive;
        if ($zip->open((string) $state['zip'], ZipArchive::RDONLY) !== true) {
            throw new RuntimeException(__('cms.update.download_failed'));
        }
        $ok = $batch === [] || $zip->extractTo($this->work.'/staging', $batch);
        $zip->close();
        if (! $ok) {
            throw new RuntimeException(__('cms.update.unpack_failed'));
        }

        $state['staged'] = $from + count($batch);
        $state['status'] = 'staging';
        if ($state['staged'] >= count($files)) {
            foreach ($files as $rel) {
                if (! is_file($this->work.'/staging/'.$rel) || is_dir($this->root.'/'.$rel)) {
                    throw new RuntimeException(__('cms.update.unpack_failed'));
                }
            }
            $state['status'] = 'staged';
        }

        return $this->save($state);
    }

    private function swap(array $state): array
    {
        @set_time_limit(300);
        ignore_user_abort(true);
        $this->preload();

        $state['secret'] = (string) ($state['secret'] ?? '') ?: Str::random(40);
        $this->save($state);
        // Also loads the HTTP client classes before their files may be replaced below.
        if (! $this->siteAnswers('/up')) {
            throw new RuntimeException(__('cms.update.check_failed_before'));
        }
        $this->maintenance(true, $state['secret']);

        // The database copy is taken once visitors are held at the maintenance page: an order or
        // message sent while it was being made would otherwise be lost if the update is undone.
        try {
            BackupManager::snapshotTo($this->work.'/rollback/database.sqlite');
        } catch (Throwable $e) {
            $this->maintenance(false);
            throw $e;
        }

        // From here on, every file is written to the journal before it is touched. If this request
        // is killed part-way, the next step finds 'swapping' and puts back exactly what moved.
        $state['status'] = 'swapping';
        $this->save($state);
        $journal = $this->work.'/rollback/journal.txt';
        File::ensureDirectoryExists(dirname($journal), 0755);
        File::put($journal, '');

        $moved = $created = [];
        try {
            foreach ($this->files() as $rel) {
                $live = $this->root.'/'.$rel;
                File::ensureDirectoryExists(dirname($live), 0755);
                if (basename($rel) === '.htaccess' && is_file($live)) {
                    // Keep what the host added (cPanel's PHP version block, cache rules).
                    File::put($this->work.'/staging/'.$rel, self::mergeHtaccess((string) File::get($live), (string) File::get($this->work.'/staging/'.$rel)));
                }
                if (is_file($live)) {
                    $aside = $this->work.'/rollback/files/'.$rel;
                    File::ensureDirectoryExists(dirname($aside), 0755);
                    UpdateJournal::append($journal, 'M '.$rel."\n");
                    if (! @rename($live, $aside)) {
                        throw new RuntimeException(__('cms.update.swap_failed', ['file' => $rel]));
                    }
                    $moved[] = $rel;
                } else {
                    UpdateJournal::append($journal, 'C '.$rel."\n");
                    $created[] = $rel;
                }
                if (! @rename($this->work.'/staging/'.$rel, $live)) {
                    if (! is_file($live)) {
                        $created = array_values(array_diff($created, [$rel]));
                    }
                    throw new RuntimeException(__('cms.update.swap_failed', ['file' => $rel]));
                }
            }
        } catch (Throwable $e) {
            $this->putFilesBack($moved, $created);
            throw $e;
        }

        UpdateJournal::writeJson($this->work.'/rollback/moved.json', $moved);
        UpdateJournal::writeJson($this->work.'/rollback/created.json', $created);
        File::deleteDirectory($this->work.'/staging');
        $this->forgetCompiledCode();

        // fail() puts the old files back.
        if (! $this->siteAnswers('/up')) {
            throw new RuntimeException(__('cms.update.check_failed_after', ['version' => $state['to'] ?? '']));
        }

        $state['status'] = 'swapped';

        return $this->save($state);
    }

    /** Runs on the new version: database updates, then a last look at the home page. */
    private function finish(array $state): array
    {
        @set_time_limit(300);
        ignore_user_abort(true);
        $this->preload();
        // A time-out or out-of-memory error is not an exception: without this the site would stay
        // on the "Updating" page with half-run database updates.
        register_shutdown_function(function () {
            $error = error_get_last();
            if ($error !== null && in_array($error['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR], true)
                && ($this->state()['status'] ?? '') === 'swapped') {
                @set_time_limit(120);
                $this->fail(__('cms.update.check_failed_after', ['version' => $this->state()['to'] ?? '']).' '.$error['message']);
            }
        });

        $this->restoreHostBlocks();
        Artisan::call('migrate', ['--force' => true]);
        $this->rescueOwnThemes((string) ($state['from'] ?? ''));
        Artisan::call('optimize:clear');
        Cms::flushMemoryCache();

        if (! $this->siteAnswers('/') || ! $this->siteAnswers('/up')) {
            throw new RuntimeException(__('cms.update.check_failed_after', ['version' => $state['to'] ?? '']));
        }

        $this->maintenance(false);
        File::delete((string) ($state['zip'] ?? ''));
        File::delete($this->work.'/files.json');
        unset($state['secret'], $state['zip']);
        $state['status'] = 'done';
        $state['finished_at'] = now()->getTimestamp();
        // The backup was made for this update; the next one needs a new backup.
        unset($state['backup_at'], $state['backup_user']);

        return $this->save($state);
    }

    /**
     * The database update normally does this. It is skipped when the database already had it: the
     * owner undid an earlier update, then restored a backup made after that update.
     */
    private function rescueOwnThemes(string $from): void
    {
        if ($from === '') {
            return;
        }
        $journal = new UpdateJournal($this->root, $this->work);
        foreach (OwnThemeRescue::ADDED_IN as $slug => $addedIn) {
            if (version_compare($from, $addedIn, '<') && is_file($this->work.'/rollback/files/themes/'.$slug.'/theme.json') && empty($journal->rescues()[$slug]['done'])) {
                OwnThemeRescue::keep($slug, $journal, true);
            }
        }
    }

    /** Goes back to the version before the last update, files and database. */
    public function undo(): array
    {
        $lock = $this->lock();
        if ($lock === null) {
            throw new RuntimeException(__('cms.update.already_running'));
        }

        try {
            if (! $this->canUndo()) {
                throw new RuntimeException(__('cms.update.nothing_to_undo'));
            }
            @set_time_limit(300);
            ignore_user_abort(true);
            $this->preload();
            $state = $this->state();
            $secret = $this->undoSecret();

            // Saved before the site closes and any file moves: until everything is back, a new update
            // must not delete the undo copy, even if the host stops this request. When this can't be
            // saved (a full disk), Undo stops here with the site still open.
            $this->save(['restore_pending' => true] + $this->state());
            try {
                $this->maintenance(true, $secret);
                $this->restoreEverything();
            } catch (Throwable $e) {
                rescue(fn () => $this->save(['error' => $e->getMessage()] + $this->state()));
                throw $e;
            } finally {
                $this->maintenance(false);
            }

            File::deleteDirectory($this->work.'/rollback');

            return $this->save(['status' => 'undone', 'from' => $state['to'] ?? null, 'to' => $state['from'] ?? null, 'finished_at' => now()->getTimestamp()]);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Puts the site back as it was, takes the "Updating" page down and records why. */
    private function fail(string $reason): array
    {
        $state = $this->state();
        $restored = true;
        try {
            if (is_file($this->work.'/rollback/journal.txt') || is_file($this->work.'/rollback/moved.json')) {
                // The swap had started (and database updates may have run).
                $this->restoreEverything();
            }
        } catch (Throwable $e) {
            $restored = false;
            $reason .= ' '.__('cms.update.restore_failed', ['error' => $e->getMessage()]);
        } finally {
            $this->maintenance(false);
        }

        File::deleteDirectory($this->work.'/staging');
        if ($restored) {
            // Kept otherwise, for another try (see restorePending).
            File::deleteDirectory($this->work.'/rollback');
        }
        File::delete((string) ($state['zip'] ?? ''));
        File::delete($this->work.'/files.json');

        return $this->save([
            'status' => 'failed',
            'from' => $state['from'] ?? null,
            'to' => $state['to'] ?? null,
            'error' => $reason,
            'restore_pending' => ! $restored,
            'database_restored' => ! empty($this->state()['database_restored']),
            'finished_at' => now()->getTimestamp(),
        ]);
    }

    private function restoreEverything(): void
    {
        [$moved, $created] = $this->undoLists();
        $this->removeRescuedThemes();
        $failure = null;
        try {
            $this->putFilesBack($moved, $created);
        } catch (Throwable $e) {
            // The database still goes back: nearly every file is the old version's again.
            $failure = $e;
        }
        $this->forgetCompiledCode();

        $database = $this->work.'/rollback/database.sqlite';
        if (is_file($database) && empty($this->state()['database_restored'])) {
            BackupManager::replaceLiveDatabase($database);
            // Another try for the files must not take away what was saved on the site since. Noted
            // in the state too, in case the copy can't be renamed.
            if (! @rename($database, $database.'.restored')) {
                $this->save(['database_restored' => true] + $this->state());
            }
        }
        Cms::flushMemoryCache();
        $this->forgetPublicThemeCopies($moved, $created);

        if ($failure !== null) {
            throw $failure;
        }
    }

    /**
     * What to put back and what to delete. Every file in rollback/files is an old file that was
     * moved aside, whatever the lists say, so a damaged list never loses one. A file counts as
     * created only if the new copy really left staging.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    private function undoLists(): array
    {
        $moved = UpdateJournal::readJson($this->work.'/rollback/moved.json');
        $created = UpdateJournal::readJson($this->work.'/rollback/created.json');

        $files = $this->work.'/rollback/files';
        if (is_dir($files)) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($files, FilesystemIterator::SKIP_DOTS)) as $file) {
                $moved[] = str_replace('\\', '/', substr($file->getPathname(), strlen($files) + 1));
            }
        }
        $journal = (string) @file_get_contents($this->work.'/rollback/journal.txt');
        // A last line without its line break was cut short.
        foreach (explode("\n", substr($journal, 0, (int) strrpos($journal, "\n"))) as $line) {
            [$kind, $rel] = array_pad(explode(' ', $line, 2), 2, '');
            if ($kind === 'M') {
                $moved[] = $rel;
            } elseif ($kind === 'C' && ! is_file($this->work.'/staging/'.$rel) && is_file($this->root.'/'.$rel)) {
                $created[] = $rel;
            }
        }
        $safe = fn (array $list): array => array_values(array_unique(array_filter($list,
            fn ($rel) => is_string($rel) && $rel !== '' && ! preg_match('#(^|/)\.\.(/|$)|^/|^[A-Za-z]:|\\\\#', $rel))));

        return [$safe($moved), $safe($created)];
    }

    /** The renamed copies of the owner's themes, with anything added to them since the update. */
    private function removeRescuedThemes(): void
    {
        foreach ((new UpdateJournal($this->root, $this->work))->rescues() as $rescue) {
            $slug = (string) ($rescue['slug'] ?? '');
            if (! ExtensionSlug::isValid($slug)) {
                continue;
            }
            try {
                File::deleteDirectory($this->root.'/themes/'.$slug);
                File::deleteDirectory($this->root.'/public/theme-assets/'.$slug);
                if (! empty($rescue['backup'])) {
                    $backup = $this->root.'/storage/app/private/extension-backups/theme/'.$slug;
                    File::deleteDirectory($backup);
                    File::delete($backup.'.json');
                }
            } catch (Throwable) {
                // A leftover copy does no harm; the old files and database matter more.
            }
        }
    }

    /**
     * The updater in 1.1.4 and 1.1.5 replaced .htaccess without keeping the host's blocks, and it is
     * the old version that swaps the files. Changes nothing when the swap already kept them.
     */
    private function restoreHostBlocks(): void
    {
        foreach (UpdateJournal::readJson($this->work.'/rollback/moved.json') as $rel) {
            $live = $this->root.'/'.$rel;
            $old = $this->work.'/rollback/files/'.$rel;
            if (basename($rel) !== '.htaccess' || ! is_file($old) || ! is_file($live)) {
                continue;
            }
            $current = File::get($live);
            $merged = self::mergeHtaccess(File::get($old), $current);
            if ($merged !== $current) {
                File::replace($live, $merged, fileperms($live) & 0777);
            }
        }
    }

    /**
     * The new .htaccess, with the blocks the host or the owner's tools added to the old one put
     * back on top: cPanel's "php -- BEGIN cPanel-generated handler" (the PHP version), LiteSpeed
     * cache and similar "# BEGIN x" ... "# END x" sections.
     */
    public static function mergeHtaccess(string $old, string $new): string
    {
        preg_match_all('/^#\s*(?:php\s*--\s*)?BEGIN\s+(.+?)\s*$.*?^#\s*(?:php\s*--\s*)?END\s+\1\s*$/ims', $old, $blocks);
        $keep = [];
        foreach ($blocks[0] as $block) {
            if (! str_contains($new, trim($block))) {
                $keep[] = rtrim($block);
            }
        }

        return $keep === [] ? $new : implode("\n\n", $keep)."\n\n".$new;
    }

    /**
     * The order lets an Undo the host stops part-way be finished: the site's own code goes back last,
     * in one short burst, and only then are the new version's extra files deleted. Until its old copy
     * is back, the new code (this class included) still needs them.
     *
     * @param  list<string>  $moved
     * @param  list<string>  $created
     */
    private function putFilesBack(array $moved, array $created): void
    {
        [$code, $rest] = collect($moved)->reverse()
            ->partition(fn (string $rel) => preg_match('#^(app|bootstrap|config|lang|resources|routes)/#', $rel) === 1);
        $failed = [];
        foreach ($rest->concat($code) as $rel) {
            $aside = $this->work.'/rollback/files/'.$rel;
            if (! is_file($aside)) {
                continue;
            }
            $target = $this->root.'/'.$rel;
            // Its folder may hold nothing else from before the update, so it may not exist any more.
            try {
                File::ensureDirectoryExists(dirname($target), 0755);
                $back = @rename($aside, $target);
            } catch (Throwable) {
                // The folder can't be made: this file waits for another try, the rest still go back.
                $back = false;
            }
            if (! $back) {
                $failed[] = $rel;
            }
        }
        // Anything also in the first list has just been put back.
        $created = array_diff($created, $moved);
        foreach ($created as $rel) {
            @unlink($this->root.'/'.$rel);
        }
        // Theme and add-on folders the update made are empty now: remove them, or a stray empty
        // theme would show up in Themes. Only there: an empty folder elsewhere (storage/...) may
        // have been there before the update and still be needed.
        foreach ($created as $rel) {
            if (preg_match('#^(themes|addons)/#', $rel)) {
                for ($dir = dirname($rel); str_contains($dir, '/') && @rmdir($this->root.'/'.$dir); $dir = dirname($dir)) {
                }
            }
        }
        if ($failed !== []) {
            throw new RuntimeException(__('cms.update.files_not_restored', ['files' => mb_scrub(implode(', ', array_slice($failed, 0, 5)))]));
        }
    }

    /**
     * The public copies of theme files are only refreshed when the theme's style.css is newer,
     * and the files put back are older, so the copy of every theme this touched is made again
     * from the restored files. Best effort: a theme's public copy is also made on its next page view.
     */
    private function forgetPublicThemeCopies(array $moved, array $created): void
    {
        $slugs = [];
        foreach (array_merge($moved, $created) as $rel) {
            if (preg_match('#^themes/([a-z0-9-]+)/#', $rel, $m)) {
                $slugs[$m[1]] = true;
            }
        }
        foreach (array_keys($slugs) as $slug) {
            $public = $this->root.'/public/theme-assets/'.$slug;
            // Rebuilt straight away for a theme that is still there: pages and demo content point
            // at its files (Starter's placeholder pictures) even while another theme is active.
            $assets = $this->root.'/themes/'.$slug.'/assets';
            try {
                File::deleteDirectory($public);
                if (File::isDirectory($assets)) {
                    ThemeManager::copyPublicAssets($assets, $public);
                }
            } catch (Throwable) {
            }
        }
    }

    /**
     * Loads, while the old files are still in place, the classes used after files are swapped,
     * so one request never mixes a class from the old version with one from the new.
     */
    private function preload(): void
    {
        foreach ([BackupManager::class, Cms::class, ExtensionReplacer::class, ExtensionSlug::class, ThemeManager::class, UpdateJournal::class, MaintenanceModeBypassCookie::class,
            UpCommand::class, DownCommand::class,
            JsonResponse::class, Cookie::class] as $class) {
            class_exists($class);
        }
    }

    /** Cached lists of packages, settings and compiled PHP still describe the old files. */
    private function forgetCompiledCode(): void
    {
        foreach (['packages.php', 'services.php', 'config.php', 'events.php', 'routes-v7.php'] as $cache) {
            @unlink($this->root.'/bootstrap/cache/'.$cache);
        }
        // Compiled page templates too: after Undo the restored templates are older than these
        // copies, so Laravel would keep showing the other version's pages.
        foreach (glob($this->root.'/storage/framework/views/*.php') ?: [] as $compiled) {
            @unlink($compiled);
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    private function maintenance(bool $down, string $secret = ''): void
    {
        if (! $this->useMaintenanceMode) {
            return;
        }
        if ($down) {
            Artisan::call('down', ['--secret' => $secret, '--retry' => 30]);
        } else {
            Artisan::call('up');
        }
    }

    /** @return list<string> */
    private function files(): array
    {
        $files = json_decode((string) @file_get_contents($this->work.'/files.json'), true);
        if (! is_array($files)) {
            throw new RuntimeException(__('cms.update.nothing_running'));
        }

        return $files;
    }
}

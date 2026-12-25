<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentBlock;
use App\Models\Media;
use App\Models\SecurityLog;
use App\Support\Backup\BackupManager;
use App\Support\Backup\LockedFile;
use App\Support\Backup\OffsiteBackup;
use App\Support\Backup\OffsiteRestore;
use App\Support\Cms;
use App\Support\ImageVariants;
use App\Support\LongTask;
use App\Support\Security\PasswordCheck;
use App\Support\Security\SecurityService;
use App\Support\Update\UpdateChecker;
use App\Support\Update\Updater;
use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SystemController extends Controller
{
    public function index(): View
    {
        $dbPath = BackupManager::databasePath();
        $dbSize = ($dbPath && File::isFile($dbPath)) ? File::size($dbPath) : 0;

        $securityLogs = Schema::hasTable('security_logs')
            ? SecurityLog::query()->latest('id')->limit(60)->get()
            : collect();

        return view('admin.system.index', [
            'info' => [
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'cms_version' => (string) config('cms.version'),
                'database_driver' => strtoupper((string) config('database.default')),
                'database_size' => $this->formatBytes($dbSize),
                'active_theme' => Cms::activeTheme(),
                'uploads_count' => Media::count(),
                'admin_path' => '/'.SecurityService::resolveAdminPrefix(),
            ],
            'hasSavedBlocks' => ContentBlock::query()->exists(),
            'canBackupSqlite' => $dbPath !== null && File::isFile($dbPath),
            'savedBackups' => BackupManager::list(),
            'imageCopies' => ImageVariants::supported() ? ['missing' => ImageVariants::missingCount()] : null,
            'autoBackup' => BackupManager::autoEnabled(),
            'autoBackupFailedAt' => (string) Cms::setting('backup_auto_failed_at', ''),
            'offsite' => OffsiteBackup::all(),
            'offsiteHasCode' => OffsiteBackup::code() !== null,
            'maxUpload' => $this->formatBytes((int) min(UploadedFile::getMaxFilesize(), BackupManager::MAX_RESTORE_BYTES)),
            'pendingMigrations' => $this->pendingMigrations(),
            'securityLogs' => $securityLogs,
            'update' => $this->updateInfo(),
        ]);
    }

    /** What the Software updates card shows. Only cheap checks here; the site check runs on Update. */
    private function updateInfo(): array
    {
        $updater = app(Updater::class);
        $latest = UpdateChecker::latest();
        $available = UpdateChecker::available();
        $userId = (int) request()->user()?->id;
        $canUndo = $updater->canUndo();
        if ($canUndo) {
            // Lets this browser past the "Updating" page if the host stops Undo part-way.
            // The page still opens without it when the secret can't be saved (a full disk).
            rescue(fn () => Cookie::queue(MaintenanceModeBypassCookie::create($updater->undoSecret())), report: false);
        }

        return [
            'current' => UpdateChecker::currentVersion(),
            'latest' => $latest,
            'available' => $available,
            'state' => $updater->state(),
            'busy' => $updater->busy(),
            'backupFresh' => $updater->backupFresh($userId),
            'canUndo' => $canUndo,
            'restorePending' => $updater->restorePending(),
            // Shown even with no update out, so owners know in advance whether one-click will work here
            // (about 10 MB when the real size is not known yet).
            'problems' => $updater->preflight((int) ($available['zip_size'] ?? 10 * 1024 * 1024), checkLoopback: false),
        ];
    }

    public function clearSecurityLogs(): RedirectResponse
    {
        if (Schema::hasTable('security_logs')) {
            SecurityLog::query()->delete();
            SecurityLog::record('security_logs_cleared', 'warning', request()->user(), request()->user()?->email, 'Super Admin cleared the security audit log.');
        }

        return redirect()
            ->to(route('admin.system.index').'#security-audit-log')
            ->with('success', __('cms.security.logs_cleared'));
    }

    public function runMigrations(): RedirectResponse
    {
        try {
            $before = count($this->pendingMigrations());
            Artisan::call('migrate', ['--force' => true]);
            Cms::flushMemoryCache();
            $after = count($this->pendingMigrations());
            $ran = max(0, $before - $after);

            return redirect()
                ->route('admin.system.index')
                ->with('success', $ran > 0
                    ? __('cms.system.migrations_ran', ['count' => $ran])
                    : __('cms.system.migrations_up_to_date'));
        } catch (Throwable $e) {
            return redirect()
                ->route('admin.system.index')
                ->withErrors(['migrate' => __('cms.system.migrate_failed', ['error' => $e->getMessage()])]);
        }
    }

    /**
     * @return list<string>
     */
    private function pendingMigrations(): array
    {
        try {
            $migrator = app('migrator');
            $files = $migrator->getMigrationFiles(database_path('migrations'));
            $ran = $migrator->getRepository()->repositoryExists()
                ? $migrator->getRepository()->getRan()
                : [];

            return array_values(array_diff(array_keys($files), $ran));
        } catch (Throwable) {
            return [];
        }
    }

    public function backupDatabase(Request $request): StreamedResponse|RedirectResponse
    {
        if ($failed = $this->requirePassword($request)) {
            return $failed;
        }

        if (! BackupManager::available()) {
            return back()->withErrors(['backup' => __('cms.system.db_missing')]);
        }

        $backupDir = BackupManager::workFolder();
        File::ensureDirectoryExists($backupDir, 0755);

        $downloadName = 'cms-backup-'.Cms::localNow()->format('Y-m-d-His').'.sqlite';
        // Unique temp name: two backups in the same second must not share (or delete) one file.
        $tempFile = $backupDir.'/'.Str::random(16).'-'.$downloadName;

        BackupManager::clearLeftovers();
        try {
            BackupManager::snapshotTo($tempFile);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['backup' => $e->getMessage()]);
        }

        SecurityLog::record('backup_downloaded', 'warning', $request->user(), $request->user()?->email, 'Downloaded a full SQLite database backup.');

        return LongTask::sendAndDelete($tempFile, $downloadName, 'application/x-sqlite3');
    }

    /** "Save backup now": a copy kept on the server, listed under Saved backups. */
    public function saveBackup(Request $request): RedirectResponse
    {
        if (! BackupManager::available()) {
            return back()->withErrors(['backup' => __('cms.system.db_missing')]);
        }

        try {
            $name = BackupManager::create('manual');
        } catch (\RuntimeException $e) {
            return back()->withErrors(['backup' => $e->getMessage()]);
        }
        SecurityLog::record('backup_saved', 'info', $request->user(), $request->user()?->email, "Saved a backup on the server ({$name}).");

        return redirect()->to(route('admin.system.index').'#saved-backups')->with('success', __('cms.system.backup_saved'));
    }

    public function toggleAutoBackup(Request $request): RedirectResponse
    {
        $on = $request->boolean('backup_auto');
        Cms::setSetting('backup_auto', $on ? '1' : '0', 'technical');
        SecurityLog::record('backup_auto_changed', 'info', $request->user(), $request->user()?->email, 'Daily automatic backup turned '.($on ? 'on' : 'off').'.');
        if ($on) {
            BackupManager::runDailyIfDue();
        }

        return redirect()->to(route('admin.system.index').'#saved-backups')->with('success', __('cms.common.saved_success'));
    }

    public function deleteSavedBackup(Request $request, string $backup): RedirectResponse
    {
        $path = BackupManager::path($backup);
        abort_if($path === null, 404);
        File::delete($path);
        SecurityLog::record('backup_deleted', 'warning', $request->user(), $request->user()?->email, "Deleted saved backup {$backup}.");

        return redirect()->to(route('admin.system.index').'#saved-backups')->with('success', __('cms.system.backup_deleted'));
    }

    /**
     * Replace the whole database with a saved backup or an uploaded .sqlite file. Needs the
     * password, checks the file, saves a safety copy first, then signs everyone out.
     */
    public function restoreBackup(Request $request): RedirectResponse
    {
        $request->validate([
            'saved_backup' => ['nullable', 'string', 'max:200'],
            'recovery_code' => ['nullable', 'string', 'max:100'],
            'backup_file' => ['nullable', 'file', 'max:'.(BackupManager::MAX_RESTORE_BYTES / 1024)],
        ]);
        if ($failed = $this->requirePassword($request)) {
            return $failed;
        }
        if (! BackupManager::available()) {
            return back()->withErrors(['restore' => __('cms.system.db_missing')]);
        }

        $upload = null;
        $opened = null;
        if ($request->hasFile('backup_file')) {
            $upload = BackupManager::workFolder().'/upload-'.Str::random(16).'.sqlite';
            File::ensureDirectoryExists(dirname($upload), 0755);
            File::copy($request->file('backup_file')->getRealPath(), $upload);
            $source = $upload;
            $label = 'uploaded file '.Str::limit((string) $request->file('backup_file')->getClientOriginalName(), 80);
        } else {
            $source = BackupManager::path((string) $request->input('saved_backup', ''));
            $label = 'saved backup '.$request->input('saved_backup');
        }

        try {
            if ($source === null) {
                return back()->withErrors(['restore' => __('cms.system.restore_pick')]);
            }
            if (LockedFile::isLocked($source)) {
                if (trim((string) $request->input('recovery_code')) === '') {
                    return back()->withErrors(['restore' => __('cms.offsite.enter_code')]);
                }
                $opened = OffsiteRestore::open($source, (string) $request->input('recovery_code'));
                $source = $opened->database;
            }
            if ($problem = BackupManager::inspect($source, $upload !== null && $opened === null)) {
                return back()->withErrors(['restore' => $problem]);
            }

            $email = (string) $request->user()?->email;
            $safety = BackupManager::restore($source);
            OffsiteBackup::forgetUnfinished();
            $missing = $opened?->installExtensions() ?? [];
        } catch (\RuntimeException $e) {
            return back()->withErrors(['restore' => $e->getMessage()]);
        } finally {
            $opened?->close();
            if ($upload !== null) {
                File::delete($upload);
            }
        }

        SecurityLog::record('backup_restored', 'warning', null, $email, "Restored the database from {$label}. Safety copy: {$safety}.");

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $done = __('cms.system.restore_done');
        if ($missing !== []) {
            $done .= ' '.__('cms.offsite.extensions_missing', ['names' => implode(', ', $missing)]);
        }

        return redirect()->route('login')->with('status', $done);
    }

    /** Creates smaller WebP copies for older uploads, a few per click so shared hosting never times out. */
    public function createImageCopies(): RedirectResponse
    {
        [$done, $left] = ImageVariants::generateMissing();

        return redirect()->to(route('admin.system.index').'#image-copies')
            ->with('success', __('cms.system.images_done', ['done' => $done, 'left' => $left]));
    }

    private function requirePassword(Request $request): ?RedirectResponse
    {
        $error = PasswordCheck::error($request->user(), (string) $request->input('current_password', ''));

        return $error === null ? null : back()->withErrors(['current_password' => $error]);
    }

    public function clearCache(): RedirectResponse
    {
        Artisan::call('optimize:clear');
        Cms::flushMemoryCache();

        return redirect()
            ->route('admin.system.index')
            ->with('success', __('cms.system.cache_cleared'));
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2).' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }
}

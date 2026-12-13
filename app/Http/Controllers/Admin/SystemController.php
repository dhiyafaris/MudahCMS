<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\SecurityLog;
use App\Support\Cms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class SystemController extends Controller
{
    public function index(): View
    {
        $dbPath = $this->sqliteDatabasePath();
        $dbSize = ($dbPath && File::isFile($dbPath)) ? File::size($dbPath) : 0;

        $securityLogs = \Illuminate\Support\Facades\Schema::hasTable('security_logs')
            ? \App\Models\SecurityLog::query()->latest('id')->limit(60)->get()
            : collect();

        return view('admin.system.index', [
            'info' => [
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'cms_version' => (string) config('cms.version', '1.1.3'),
                'database_driver' => strtoupper((string) config('database.default')),
                'database_size' => $this->formatBytes($dbSize),
                'active_theme' => Cms::activeTheme(),
                'uploads_count' => Media::count(),
                'admin_path' => '/'.\App\Support\Security\SecurityService::resolveAdminPrefix(),
            ],
            'canBackupSqlite' => $dbPath !== null && File::isFile($dbPath),
            'pendingMigrations' => $this->pendingMigrations(),
            'securityLogs' => $securityLogs,
        ]);
    }

    public function clearSecurityLogs(): RedirectResponse
    {
        if (\Illuminate\Support\Facades\Schema::hasTable('security_logs')) {
            \App\Models\SecurityLog::query()->delete();
            \App\Models\SecurityLog::record('security_logs_cleared', 'warning', request()->user(), request()->user()?->email, 'Super Admin cleared the security audit log.');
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
                ->withErrors(['migrate' => 'Migration failed: '.$e->getMessage()]);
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

    public function backupDatabase(Request $request): BinaryFileResponse|RedirectResponse
    {
        $validated = $request->validate(['current_password' => ['required', 'string']]);
        if (! Hash::check($validated['current_password'], (string) $request->user()->password)) {
            return back()->withErrors(['current_password' => __('cms.auth.invalid_credentials')]);
        }

        $dbPath = $this->sqliteDatabasePath();
        if (! $dbPath || ! File::isFile($dbPath)) {
            return back()->withErrors(['backup' => 'SQLite database file not found.']);
        }

        $backupDir = storage_path('app/private/backups');
        if (! File::isDirectory($backupDir)) {
            File::makeDirectory($backupDir, 0755, true);
        }

        $downloadName = 'cms-backup-'.now()->format('Y-m-d-His').'.sqlite';
        // Unique temp name: two backups in the same second must not share (or delete) one file.
        $tempFile = $backupDir.'/'.Str::random(16).'-'.$downloadName;

        // Clean up any stale temporary backups older than 1 hour
        foreach (File::files($backupDir) as $oldFile) {
            if (time() - $oldFile->getMTime() > 3600) {
                @File::delete($oldFile->getPathname());
            }
        }

        try {
            // VACUUM INTO guarantees a consistent, clean snapshot even under WAL mode
            $escaped = str_replace("'", "''", $tempFile);
            DB::statement("VACUUM INTO '{$escaped}'");
        } catch (Throwable) {
            // Fallback to direct file copy if SQLite version lacks VACUUM INTO
            File::copy($dbPath, $tempFile);
        }

        SecurityLog::record('backup_downloaded', 'warning', $request->user(), $request->user()?->email, 'Downloaded a full SQLite database backup.');

        return response()
            ->download($tempFile, $downloadName, [
                'Content-Type' => 'application/x-sqlite3',
            ])
            ->deleteFileAfterSend(true);
    }

    public function clearCache(): RedirectResponse
    {
        Artisan::call('optimize:clear');
        Cms::flushMemoryCache();

        return redirect()
            ->route('admin.system.index')
            ->with('success', __('cms.system.cache_cleared'));
    }

    private function sqliteDatabasePath(): ?string
    {
        if (config('database.default') !== 'sqlite') {
            return null;
        }

        $configured = (string) config('database.connections.sqlite.database', database_path('database.sqlite'));
        if ($configured === ':memory:') {
            return null;
        }

        return $configured;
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

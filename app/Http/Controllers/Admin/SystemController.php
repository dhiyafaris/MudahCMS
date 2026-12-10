<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Support\Cms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class SystemController extends Controller
{
    public function index(): View
    {
        $dbPath = $this->sqliteDatabasePath();
        $dbSize = ($dbPath && File::isFile($dbPath)) ? File::size($dbPath) : 0;

        return view('admin.system.index', [
            'info' => [
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'database_driver' => strtoupper((string) config('database.default')),
                'database_size' => $this->formatBytes($dbSize),
                'active_theme' => Cms::activeTheme(),
                'uploads_count' => Media::count(),
            ],
            'canBackupSqlite' => $dbPath !== null && File::isFile($dbPath),
        ]);
    }

    public function backupDatabase(): BinaryFileResponse|RedirectResponse
    {
        $dbPath = $this->sqliteDatabasePath();
        if (! $dbPath || ! File::isFile($dbPath)) {
            return back()->withErrors(['backup' => 'SQLite database file not found.']);
        }

        $backupDir = storage_path('app/private/backups');
        if (! File::isDirectory($backupDir)) {
            File::makeDirectory($backupDir, 0755, true);
        }

        $downloadName = 'cms-backup-'.now()->format('Y-m-d-His').'.sqlite';
        $tempFile = $backupDir.'/'.$downloadName;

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

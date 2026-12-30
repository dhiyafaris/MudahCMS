<?php

namespace App\Support\Backup;

use App\Support\Cms;
use App\Support\LongTask;
use App\Support\ThemeManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * One ZIP with everything a site owner needs to rebuild their site on top of a fresh copy of
 * the same version: the database, uploaded files, their own themes and add-ons, and .env
 * (which holds the key that unlocks 2FA codes and saved secrets).
 */
class FullBackup
{
    /** Folders copied as they are. Program files are not included: they come from the release ZIP. */
    private const FOLDERS = ['public/uploads', 'themes', 'addons'];

    public static function available(): bool
    {
        return class_exists(ZipArchive::class) && BackupManager::available();
    }

    /** Builds the ZIP in a private folder and returns its path. The caller deletes it after sending. */
    public static function build(): string
    {
        return self::pack(self::FOLDERS, [
            '.env' => File::isFile(base_path('.env')) ? File::get(base_path('.env')) : null,
            'RESTORE.txt' => self::instructions(),
        ]);
    }

    /**
     * The same without photos, for copies kept outside the hosting. Restored by OffsiteRestore on a site
     * that has its own .env, so of that file only the key comes along. Built-in themes come with the CMS.
     */
    public static function essentials(): string
    {
        $themes = array_filter(File::directories(base_path('themes')), fn ($dir) => ! ThemeManager::isBuiltIn(basename($dir)));

        return self::pack([...array_map(fn ($dir) => 'themes/'.basename($dir), array_values($themes)), 'addons'], [
            OffsiteRestore::DETAILS => json_encode([
                'format' => 1,
                'version' => (string) config('cms.version'),
                'made_at' => now()->toIso8601String(),
                'app_key' => (string) config('app.key'),
            ]),
        ]);
    }

    /**
     * @param  list<string>  $folders
     * @param  array<string, string|null>  $texts  name inside the ZIP => contents
     */
    private static function pack(array $folders, array $texts): string
    {
        if (! self::available()) {
            throw new RuntimeException('Full backups need the PHP zip extension and the SQLite database file.');
        }

        LongTask::allow(300);
        $dir = BackupManager::workFolder();
        File::ensureDirectoryExists($dir, 0755);
        $token = Str::random(16);
        $zipPath = $dir.'/full-'.$token.'.zip';
        $dbCopy = $dir.'/full-'.$token.'.sqlite';

        BackupManager::clearLeftovers();
        // The database is there twice while the ZIP is made: as a copy, and inside it.
        $bytes = 2 * File::size((string) BackupManager::databasePath());
        foreach ($folders as $folder) {
            foreach (self::files($folder) as $path) {
                $bytes += (int) @filesize($path);
            }
        }
        BackupManager::requireSpace($bytes);

        try {
            BackupManager::snapshotTo($dbCopy);

            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the backup ZIP.');
            }
            $zip->addFile($dbCopy, 'database/database.sqlite');
            foreach (array_filter($texts, 'is_string') as $name => $text) {
                $zip->addFromString($name, $text);
            }
            foreach ($folders as $folder) {
                self::addFolder($zip, $folder);
            }
            if (! $zip->close()) {
                throw new RuntimeException('Could not finish the backup ZIP.');
            }
        } catch (\Throwable $e) {
            File::delete($zipPath);
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), 0, $e);
        } finally {
            File::delete($dbCopy);
        }

        return $zipPath;
    }

    private static function addFolder(ZipArchive $zip, string $folder): void
    {
        foreach (self::files($folder) as $name => $path) {
            $zip->addFile($path, $name);
            // Photos are already compressed: storing them as they are keeps big backups fast.
            if (preg_match('/\.(jpe?g|png|gif|webp|avif|mp4|webm|zip|pdf)$/i', $name)) {
                $zip->setCompressionName($name, ZipArchive::CM_STORE);
            }
        }
    }

    /** @return iterable<string, string> name inside the ZIP => path on disk */
    private static function files(string $folder): iterable
    {
        $root = base_path($folder);
        if (! File::isDirectory($root)) {
            return;
        }

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! $file->isFile() || $file->isLink()) {
                continue;
            }
            yield $folder.'/'.ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($root))), '/') => $file->getPathname();
        }
    }

    private static function instructions(): string
    {
        $version = (string) config('cms.version');
        $made = Cms::localNow()->format('Y-m-d H:i').' ('.Cms::siteTimezone().')';

        return <<<TXT
        Mudah CMS full backup (version {$version}, made {$made})

        Keep this file private: .env holds your site's secret key.

        To rebuild the site:
        1. Upload and extract mudah-cms-{$version}.zip (the same version) as for a new site,
           but do not run the setup wizard.
        2. Extract this backup over it, replacing files: .env, database/database.sqlite,
           public/uploads, themes and addons.
        3. Open the site and sign in with your usual account.

        Sandaran penuh Mudah CMS. Simpan fail ini secara peribadi: .env mengandungi kunci rahsia laman.
        Untuk membina semula: pasang mudah-cms-{$version}.zip (versi yang sama) tanpa wizard pemasangan,
        ekstrak sandaran ini di atasnya (gantikan fail), kemudian log masuk seperti biasa.
        TXT;
    }
}

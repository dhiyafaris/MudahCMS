<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

class PackageCpanelCommand extends Command
{
    protected $signature = 'cms:package-cpanel {--output= : Optional custom output path for the ZIP archive} {--upgrade : Build an upgrade-only ZIP that excludes .env, SQLite database, and user uploads}';

    /** Never shipped: local secrets, private agent notes, and this machine's install state. */
    private const ALWAYS_EXCLUDED_FILES = [
        '.env',
        'storage/app/mudah-installed.lock',
        'storage/app/install.lock',
        'auth.json',
        '.phpunit.result.cache',
    ];

    /** Keys and other databases left in the project folder. vendor/ is skipped: packages may bring such files. */
    private const PRIVATE_FILES = '#^(?!vendor/)(?!resources/update-key\.pem$)(?!database/database\.sqlite$).*(\.(pem|key|sql|p12|pfx|locked)|\.sqlite[^/]*)$#iD';

    /** Agent instruction files are skipped in every folder, vendor packages included. */
    private const EXCLUDED_BASENAMES = ['CLAUDE.md', 'CLAUDE.local.md', 'AGENTS.md'];

    protected $description = 'Create a clean single-folder public_html ZIP package ready for cPanel File Manager upload';

    public function handle(): int
    {
        if (! class_exists(ZipArchive::class)) {
            $this->error('PHP zip extension (ZipArchive) is not available.');

            return self::FAILURE;
        }

        $isUpgrade = (bool) $this->option('upgrade');

        // A fresh ZIP may only carry an empty database: refuse one that holds accounts or content.
        $databasePath = base_path('database/database.sqlite');
        if (! $isUpgrade && is_file($databasePath) && ! $this->isCleanDatabase($databasePath)) {
            $this->error('database/database.sqlite contains users. Build fresh ZIPs from a clean checkout (or use --upgrade).');

            return self::FAILURE;
        }

        $this->call('optimize:clear');

        $defaultSuffix = $isUpgrade ? '-upgrade' : '';
        $outputPath = $this->option('output')
            ?: storage_path('app/cpanel-deploy-'.now()->format('Ymd-His').$defaultSuffix.'.zip');

        $outputDir = dirname($outputPath);
        if (! File::isDirectory($outputDir)) {
            File::makeDirectory($outputDir, 0755, true);
        }

        $zip = new ZipArchive();
        if ($zip->open($outputPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->error("Unable to create ZIP archive at: {$outputPath}");

            return self::FAILURE;
        }

        $basePath = realpath(base_path());
        $excludePrefixes = [
            'docs/',
            // Photos on this computer belong to no other site.
            'public/uploads/',
            'node_modules/',
            'tests/',
            'storage/logs/',
            // Saved backups, restore uploads and theme/add-on staging folders: never ship them.
            'storage/app/private/',
            'storage/framework/cache/data/',
            'storage/framework/sessions/',
            'storage/framework/views/',
            'storage/framework/testing/',
        ];

        // Files kept even though their folder is excluded. The uploads folder's rules file is always
        // updated: since v1.1.3 it serves images only.
        $keepFiles = ['storage/app/private/.gitignore', 'public/uploads/.htaccess'];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($basePath, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        $fileCount = 0;
        $addedDirs = [];

        foreach ($iterator as $fileInfo) {
            $fullPath = $fileInfo->getRealPath();
            if (! $fullPath || $fullPath === realpath($outputPath)) {
                continue;
            }

            $relative = ltrim(str_replace('\\', '/', substr($fullPath, strlen($basePath))), '/');

            if ($relative === 'docs' || str_ends_with($relative, '.zip')) {
                continue;
            }
            // Top-level dot-folders (.git, .github, .claude, editor and tool folders) never ship.
            if (str_starts_with($relative, '.') && ($fileInfo->isDir() || str_contains($relative, '/'))) {
                continue;
            }

            if (str_starts_with($relative, 'bootstrap/cache/') && str_ends_with($relative, '.php')) {
                continue;
            }

            if (in_array($relative, self::ALWAYS_EXCLUDED_FILES, true)
                || preg_match(self::PRIVATE_FILES, $relative) === 1
                || in_array(basename($relative), self::EXCLUDED_BASENAMES, true)
                || (str_starts_with($relative, '.env.') && $relative !== '.env.example')
                || ($isUpgrade && $relative === 'database/database.sqlite')) {
                continue;
            }

            $skip = false;
            foreach (in_array($relative, $keepFiles, true) ? [] : $excludePrefixes as $prefix) {
                if (str_starts_with($relative.'/', $prefix) || str_starts_with($relative, $prefix)) {
                    $skip = true;
                    break;
                }
            }
            if ($skip) {
                continue;
            }

            if ($fileInfo->isDir()) {
                $dirEntry = rtrim($relative, '/').'/';
                if (! isset($addedDirs[$dirEntry])) {
                    $zip->addEmptyDir($relative);
                    $zip->setExternalAttributesName($dirEntry, ZipArchive::OPSYS_UNIX, 040755 << 16);
                    $addedDirs[$dirEntry] = true;
                }
            } else {
                $zip->addFile($fullPath, $relative);
                $unixMode = $relative === 'artisan' ? 0100755 : 0100644;
                $zip->setExternalAttributesName($relative, ZipArchive::OPSYS_UNIX, $unixMode << 16);
                $fileCount++;
            }
        }

        if (! $isUpgrade) {
            // A clean production .env with no APP_KEY: each site creates its own on first visit.
            $zip->addFromString('.env', $this->productionEnv());
            $zip->setExternalAttributesName('.env', ZipArchive::OPSYS_UNIX, 0100644 << 16);
            $fileCount++;
        }

        // Ensure required writable storage directories exist with safe 0755 Unix permissions
        $requiredDirs = [
            'storage/framework/cache/data',
            'storage/framework/sessions',
            'storage/framework/views',
            'storage/logs',
            'bootstrap/cache',
        ];
        if (! $isUpgrade) {
            $requiredDirs[] = 'public/uploads';
        }

        foreach ($requiredDirs as $dir) {
            $dirEntry = rtrim($dir, '/').'/';
            if (! isset($addedDirs[$dirEntry])) {
                $zip->addEmptyDir($dir);
                $addedDirs[$dirEntry] = true;
            }
            $zip->setExternalAttributesName($dirEntry, ZipArchive::OPSYS_UNIX, 040755 << 16);
        }

        $zip->close();

        $sizeMb = number_format(filesize($outputPath) / 1048576, 2);
        $this->info("Created cPanel ZIP ({$fileCount} files, {$sizeMb} MB): {$outputPath}");
        $this->line($isUpgrade
            ? 'Next step: Back up the site, upload this ZIP into public_html, click Extract (overwrite), then open System & Backup and click Run Database Updates.'
            : 'Next step: Upload this ZIP into your cPanel public_html folder, click Extract, and open the site to run the setup wizard.');

        return self::SUCCESS;
    }

    private function productionEnv(): string
    {
        $env = (string) File::get(base_path('.env.example'));
        $values = [
            'APP_ENV' => 'production',
            'APP_KEY' => '',
            'APP_DEBUG' => 'false',
            'APP_URL' => 'https://yourdomain.com',
            'LOG_LEVEL' => 'error',
        ];
        foreach ($values as $key => $value) {
            $env = preg_replace('/^'.$key.'=.*$/m', $key.'='.$value, $env) ?? $env;
        }

        return $env;
    }

    private function isCleanDatabase(string $path): bool
    {
        try {
            $pdo = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $hasUsers = (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'users'")->fetchColumn();

            return ! $hasUsers || (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
        } catch (\Throwable) {
            return false;
        }
    }
}

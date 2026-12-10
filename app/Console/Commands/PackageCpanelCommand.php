<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

class PackageCpanelCommand extends Command
{
    protected $signature = 'cms:package-cpanel {--output= : Optional custom output path for the ZIP archive}';

    protected $description = 'Create a clean single-folder public_html ZIP package ready for cPanel File Manager upload';

    public function handle(): int
    {
        if (! class_exists(ZipArchive::class)) {
            $this->error('PHP zip extension (ZipArchive) is not available.');

            return self::FAILURE;
        }

        $this->call('optimize:clear');

        $outputPath = $this->option('output')
            ?: storage_path('app/cpanel-deploy-'.now()->format('Ymd-His').'.zip');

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
            '.git/',
            'node_modules/',
            'tests/',
            'storage/logs/',
            'storage/app/private/backups/',
            'storage/framework/cache/data/',
            'storage/framework/sessions/',
            'storage/framework/views/',
            'storage/framework/testing/',
        ];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($basePath, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        $fileCount = 0;
        foreach ($iterator as $fileInfo) {
            $fullPath = $fileInfo->getRealPath();
            if (! $fullPath || $fullPath === realpath($outputPath)) {
                continue;
            }

            $relative = ltrim(str_replace('\\', '/', substr($fullPath, strlen($basePath))), '/');

            if ($relative === '.git' || str_ends_with($relative, '.zip')) {
                continue;
            }

            $skip = false;
            foreach ($excludePrefixes as $prefix) {
                if (str_starts_with($relative.'/', $prefix) || str_starts_with($relative, $prefix)) {
                    $skip = true;
                    break;
                }
            }
            if ($skip) {
                continue;
            }

            if ($fileInfo->isDir()) {
                $zip->addEmptyDir($relative);
            } else {
                $zip->addFile($fullPath, $relative);
                $fileCount++;
            }
        }

        // Ensure required writable storage directories exist inside the archive
        foreach ([
            'storage/framework/cache/data',
            'storage/framework/sessions',
            'storage/framework/views',
            'storage/logs',
            'bootstrap/cache',
            'public/uploads',
        ] as $dir) {
            $zip->addEmptyDir($dir);
        }

        $zip->close();

        $sizeMb = number_format(filesize($outputPath) / 1048576, 2);
        $this->info("Created cPanel ZIP ({$fileCount} files, {$sizeMb} MB): {$outputPath}");
        $this->line('Next step: Upload this ZIP into your cPanel public_html folder, click Extract, and update .env (APP_URL, APP_ENV=production, APP_DEBUG=false).');

        return self::SUCCESS;
    }
}

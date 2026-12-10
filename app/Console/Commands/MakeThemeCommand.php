<?php

namespace App\Console\Commands;

use App\Support\ThemeManager;
use Illuminate\Console\Command;

class MakeThemeCommand extends Command
{
    protected $signature = 'cms:make-theme {slug : Folder slug for the new theme (e.g. client-acme)} {--name= : Display name for the theme} {--from=starter : Source theme to duplicate}';

    protected $description = 'Scaffold a new Zero-PHP sandboxed client theme';

    public function handle(): int
    {
        $slug = (string) $this->argument('slug');
        $name = (string) ($this->option('name') ?: '');
        $from = (string) ($this->option('from') ?: 'starter');

        $res = ThemeManager::duplicate($from, $slug, $name);
        if (! $res['ok']) {
            $this->error($res['error'] ?? 'Could not create theme.');

            return self::FAILURE;
        }

        $this->info("Zero-PHP theme created at themes/{$res['slug']}/ and assets synced to public/theme-assets/{$res['slug']}/.");
        $this->line('Edit templates/*.html and assets/style.css, then activate it in Admin Panel -> Theme Studio.');

        return self::SUCCESS;
    }
}

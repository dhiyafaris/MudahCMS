<?php

namespace App\Console\Commands;

use App\Support\AddonManager;
use Illuminate\Console\Command;

class MakeAddonCommand extends Command
{
    protected $signature = 'cms:make-addon {slug : Folder slug for the new add-on (e.g. promo-card)} {--name= : Display name} {--slot=shortcode : Slot (head_end, body_start, body_end, footer_top, shortcode)}';

    protected $description = 'Scaffold a new Zero-PHP, Zero-JS declarative add-on';

    public function handle(): int
    {
        $slug = (string) $this->argument('slug');
        $name = (string) ($this->option('name') ?: '');
        $slot = (string) ($this->option('slot') ?: 'shortcode');

        $res = AddonManager::scaffold($slug, $name, $slot);
        if (! $res['ok']) {
            $this->error($res['error'] ?? 'Could not create add-on.');

            return self::FAILURE;
        }

        $this->info("Zero-PHP, Zero-JS add-on created at addons/{$res['slug']}/.");
        $this->line("Enable it in Admin Panel -> Add-ons. Embed via [addon:{$res['slug']}] or {{{ addon('{$res['slug']}') }}}.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Support\Update;

use App\Models\SecurityLog;
use App\Support\ExtensionSlug;
use App\Support\ThemeManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * A site may already have its own theme in a folder that a later version uses for a built-in theme
 * (this version adds "editorial"). The one-click update moves the old files aside before putting the
 * new ones in, so right after the update the owner's theme is rebuilt from that copy under a new
 * name ("editorial-custom"), and everything that pointed at it follows: the active theme, its
 * design settings and their history, AI token limits and file history.
 *
 * Runs once, from the database update of the version that adds the built-in theme. At that moment
 * any older folder of that name can only be the owner's. Everything it adds or moves is handed to
 * the updater, so "Undo last update" and a failed update put the site back exactly as it was.
 * A manual ZIP upgrade overwrites files without keeping a copy, so there is nothing to rebuild from:
 * the upgrade notes tell those owners to rename the folder before extracting.
 */
final class OwnThemeRescue
{
    /** Every file of the built-in Editorial theme as it first shipped. Anything else in the folder is the owner's. */
    public const EDITORIAL_FILES = [
        'theme.json',
        'templates/layout.html',
        'templates/home.html',
        'templates/posts-index.html',
        'templates/post-show.html',
        'templates/page-show.html',
        'assets/css/style.css',
        'assets/js/main.js',
        'assets/fonts/OFL.txt',
        'assets/fonts/literata-latin.woff2',
        'assets/fonts/literata-latin-ext.woff2',
        'assets/fonts/literata-italic-latin.woff2',
        'assets/fonts/literata-italic-latin-ext.woff2',
    ];

    /** @return string|null The new name the owner's theme was given, or null when there was nothing to rescue. */
    public static function editorial(?Updater $updater = null): ?string
    {
        $updater ??= new Updater;
        if (! $updater->finishing()) {
            return null;
        }

        $slug = 'editorial';
        $live = ThemeManager::themesPath().'/'.$slug;
        $oldCopy = $updater->oldCopyOf($live);
        if (! File::isFile($oldCopy.'/theme.json')) {
            return null;
        }

        $newSlug = self::freeSlug($slug.'-custom');
        $newDir = ThemeManager::themesPath().'/'.$newSlug;

        // Files the owner had that this version does not ship were never moved aside.
        $leftovers = [];
        if (File::isDirectory($live)) {
            foreach (File::allFiles($live, true) as $file) {
                $rel = str_replace('\\', '/', $file->getRelativePathname());
                if (! in_array($rel, self::EDITORIAL_FILES, true)) {
                    $leftovers[$rel] = $file->getPathname();
                }
            }
        }

        try {
            if (! File::copyDirectory($oldCopy, $newDir)) {
                throw new RuntimeException("Could not copy your theme 'editorial' to '{$newSlug}'.");
            }
            foreach ($leftovers as $rel => $path) {
                $target = $newDir.'/'.$rel;
                if (! File::exists($target)) {
                    File::ensureDirectoryExists(dirname($target));
                    if (! File::copy($path, $target)) {
                        throw new RuntimeException("Could not copy '{$rel}' of your theme 'editorial'.");
                    }
                }
            }
            self::renameManifest($newDir, $newSlug);
        } catch (Throwable $e) {
            // The update then fails and puts the old files and database back; leave no half copy.
            File::deleteDirectory($newDir);
            throw $e;
        }

        $updater->addedDuringFinish(array_map(fn ($f) => $f->getPathname(), File::allFiles($newDir, true)));
        // The owner's extra files leave the read-only built-in folder; Undo puts them back.
        foreach ($leftovers as $path) {
            $updater->moveAsideDuringFinish($path);
        }

        self::moveReferences($slug, $newSlug);

        SecurityLog::record(
            'theme_renamed',
            'warning',
            null,
            null,
            "Your own theme 'editorial' now has a built-in theme of the same name, so it was kept as '{$newSlug}'."
        );

        return $newSlug;
    }

    private static function freeSlug(string $base): string
    {
        $taken = fn (string $s): bool => File::exists(ThemeManager::themesPath().'/'.$s)
            || ThemeManager::isBuiltIn($s)
            || (Schema::hasTable('settings') && DB::table('settings')->where('key', 'theme_tokens_'.$s)->exists());

        $slug = $base;
        for ($i = 2; $taken($slug); $i++) {
            $slug = $base.'-'.$i;
        }
        if (! ExtensionSlug::isValid($slug)) {
            throw new RuntimeException("Invalid theme name '{$slug}'.");
        }

        return $slug;
    }

    private static function renameManifest(string $dir, string $newSlug): void
    {
        $path = $dir.'/theme.json';
        $manifest = json_decode((string) File::get($path), true);
        if (! is_array($manifest)) {
            return;
        }
        if (array_key_exists('slug', $manifest)) {
            $manifest['slug'] = $newSlug;
        }
        // Two themes both called "Editorial" in the list would be confusing.
        if (strcasecmp(trim((string) ($manifest['name'] ?? '')), 'Editorial') === 0) {
            $manifest['name'] = 'Editorial (your copy)';
        }
        File::put($path, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
    }

    /** Database rows only: a failed update or Undo puts back the database copy taken before the update. */
    private static function moveReferences(string $old, string $new): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', 'active_theme')->where('value', $old)->update(['value' => $new, 'updated_at' => now()]);
            DB::table('settings')->where('key', 'theme_tokens_'.$old)->update(['key' => 'theme_tokens_'.$new, 'updated_at' => now()]);
        }

        if (Schema::hasTable('ai_api_tokens') && Schema::hasColumn('ai_api_tokens', 'theme_slugs')) {
            foreach (DB::table('ai_api_tokens')->whereNotNull('theme_slugs')->get(['id', 'theme_slugs']) as $token) {
                $slugs = json_decode((string) $token->theme_slugs, true);
                if (is_array($slugs) && in_array($old, $slugs, true)) {
                    $slugs = array_values(array_unique(array_map(fn ($s) => $s === $old ? $new : $s, $slugs)));
                    DB::table('ai_api_tokens')->where('id', $token->id)->update(['theme_slugs' => json_encode($slugs)]);
                }
            }
        }

        if (Schema::hasTable('revisions')) {
            // File history ("editorial:templates/home.html") and design history ("editorial").
            $rows = DB::table('revisions')
                ->where(fn ($q) => $q->where('resource_type', 'theme_file')->where('resource_key', 'like', $old.':%'))
                ->orWhere(fn ($q) => $q->where('resource_type', 'theme_tokens')->where('resource_key', $old))
                ->get(['id', 'resource_key', 'payload']);
            foreach ($rows as $rev) {
                $update = ['resource_key' => $new.substr((string) $rev->resource_key, strlen($old))];
                $payload = json_decode((string) $rev->payload, true);
                if (is_array($payload)) {
                    $payload['slug'] = $new;
                    $update['payload'] = json_encode($payload);
                }
                DB::table('revisions')->where('id', $rev->id)->update($update);
            }
        }

        // Copied, not moved: after Undo the owner's own theme still has its "restore previous version" copy.
        $backups = storage_path('app/private/extension-backups/theme');
        if (File::isDirectory($backups.'/'.$old) && ! File::exists($backups.'/'.$new)) {
            File::copyDirectory($backups.'/'.$old, $backups.'/'.$new);
        }
    }
}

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
 * (this version adds "editorial", "storefront" and "showcase"). The one-click update moves the old files aside
 * before putting the new ones in, so right after the update the owner's theme is rebuilt from that
 * copy under a new name ("<slug>-custom"), and everything that pointed at it follows: the active
 * theme, its design settings and their history, AI token limits and file history.
 *
 * Runs once, from the database update of the version that adds the built-in theme. At that moment
 * any older folder of that name can only be the owner's. Everything it adds or moves is handed to
 * the update's undo lists (UpdateJournal), so "Undo last update" and a failed update put the site back
 * exactly as it was. It must only use code that v1.1.6 already had, or code in files that are new.
 * A manual ZIP upgrade overwrites files without keeping a copy, so there is nothing to rebuild from:
 * the upgrade notes tell those owners to rename the folder before extracting.
 */
final class OwnThemeRescue
{
    /** Every file of each new built-in theme as it first shipped. Anything else in its folder is the owner's. */
    public const SHIPPED = [
        'editorial' => self::EDITORIAL_FILES,
        'storefront' => self::STOREFRONT_FILES,
        'showcase' => self::SHOWCASE_FILES,
    ];

    /** The version each of them first came with. From then on, a folder of that name is the built-in theme. */
    public const ADDED_IN = [
        'editorial' => '1.1.7',
        'storefront' => '1.1.7',
        'showcase' => '1.1.7',
    ];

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

    public const STOREFRONT_FILES = [
        'theme.json',
        'templates/layout.html',
        'templates/home.html',
        'templates/posts-index.html',
        'templates/post-show.html',
        'templates/page-show.html',
        'assets/css/style.css',
        'assets/js/main.js',
        'assets/fonts/OFL.txt',
        'assets/fonts/gabarito-latin.woff2',
        'assets/fonts/gabarito-latin-ext.woff2',
    ];

    public const SHOWCASE_FILES = [
        'theme.json',
        'templates/layout.html',
        'templates/home.html',
        'templates/posts-index.html',
        'templates/post-show.html',
        'templates/page-show.html',
        'assets/css/style.css',
        'assets/js/main.js',
        'assets/fonts/OFL.txt',
        'assets/fonts/schibsted-grotesk-latin.woff2',
        'assets/fonts/schibsted-grotesk-latin-ext.woff2',
    ];

    /**
     * @param  string  $slug  One of the keys of SHIPPED.
     * @param  bool  $again  The database already knows the new name, from an earlier update that was undone.
     * @return string|null The new name the owner's theme was given, or null when there was nothing to rescue.
     */
    public static function keep(string $slug, ?UpdateJournal $journal = null, bool $again = false): ?string
    {
        $shipped = self::SHIPPED[$slug] ?? throw new RuntimeException("'{$slug}' is not a new built-in theme.");
        // Never Updater itself: a database update must not depend on which version's is loaded.
        $journal ??= app(UpdateJournal::class);
        if (! $journal->finishing()) {
            return self::reconnect($slug);
        }

        $live = ThemeManager::themesPath().'/'.$slug;
        $oldCopy = $journal->oldCopyOf($live);
        if (! File::isFile($oldCopy.'/theme.json')) {
            return null;
        }

        // A try that the host stopped half-way: start its copy again under the same name.
        $earlier = $journal->rescues()[$slug] ?? null;
        $newSlug = $earlier['slug'] ?? ($again && ! File::exists($live.'-custom') ? $slug.'-custom' : self::freeSlug($slug.'-custom'));
        $newDir = ThemeManager::themesPath().'/'.$newSlug;
        // Whether the "restore previous version" copy under the new name is this update's own.
        $backup = $earlier['backup'] ?? ! File::exists(storage_path('app/private/extension-backups/theme/'.$newSlug));
        $journal->recordRescue($slug, $newSlug, $backup, false);
        if ($earlier !== null) {
            File::deleteDirectory($newDir);
        }

        // Files the owner had that this version does not ship were never moved aside.
        $leftovers = [];
        if (File::isDirectory($live)) {
            foreach (File::allFiles($live, true) as $file) {
                $rel = str_replace('\\', '/', $file->getRelativePathname());
                if (! in_array($rel, $shipped, true)) {
                    $leftovers[$rel] = $file->getPathname();
                }
            }
        }

        // Listed before copying: if the host stops PHP halfway through, the failed update still
        // removes the half-made copy.
        $copies = array_map(fn ($f) => $newDir.'/'.str_replace('\\', '/', $f->getRelativePathname()), File::allFiles($oldCopy, true));
        foreach (array_keys($leftovers) as $rel) {
            $copies[] = $newDir.'/'.$rel;
        }
        $journal->addedDuringFinish($copies);

        try {
            if (! File::copyDirectory($oldCopy, $newDir)) {
                throw new RuntimeException("Could not copy your theme '{$slug}' to '{$newSlug}'.");
            }
            foreach ($leftovers as $rel => $path) {
                $target = $newDir.'/'.$rel;
                if (! File::exists($target)) {
                    File::ensureDirectoryExists(dirname($target));
                    if (! File::copy($path, $target)) {
                        throw new RuntimeException("Could not copy '{$rel}' of your theme '{$slug}'.");
                    }
                }
            }
            self::renameManifest($newDir, $slug, $newSlug);
        } catch (Throwable $e) {
            // The update then fails and puts the old files and database back; leave no half copy.
            File::deleteDirectory($newDir);
            throw $e;
        }

        // The owner's extra files leave the read-only built-in folder; Undo puts them back.
        foreach ($leftovers as $path) {
            $journal->moveAsideDuringFinish($path);
        }

        self::moveReferences($slug, $newSlug);
        $journal->recordRescue($slug, $newSlug, $backup, true);

        SecurityLog::record(
            'theme_renamed',
            'warning',
            null,
            null,
            "Your own theme '{$slug}' now has a built-in theme of the same name, so it was kept as '{$newSlug}'."
        );

        return $newSlug;
    }

    /**
     * A database backup from before the update still points at the old folder name, which is now
     * the built-in theme. Restoring it runs this version's database update again, but with no update
     * in progress: then the owner's theme is found by the note left in its theme.json, and the
     * settings follow it again. Folders are left alone.
     */
    private static function reconnect(string $slug): ?string
    {
        $themes = ThemeManager::themesPath();
        // The usual name first: a copy the owner made of the kept theme may carry the same note.
        foreach (array_unique([$themes.'/'.$slug.'-custom', ...File::directories($themes)]) as $dir) {
            $manifest = json_decode((string) @file_get_contents($dir.'/theme.json'), true);
            $newSlug = basename($dir);
            if (is_array($manifest) && ($manifest['renamed_from'] ?? null) === $slug && ExtensionSlug::isValid($newSlug)) {
                self::moveReferences($slug, $newSlug);

                return $newSlug;
            }
        }

        return null;
    }

    private static function freeSlug(string $base): string
    {
        $taken = fn (string $s): bool => File::exists(ThemeManager::themesPath().'/'.$s)
            || $s === 'starter' || isset(self::SHIPPED[$s])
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

    private static function renameManifest(string $dir, string $oldSlug, string $newSlug): void
    {
        $path = $dir.'/theme.json';
        $manifest = json_decode((string) File::get($path), true);
        if (! is_array($manifest)) {
            return;
        }
        if (array_key_exists('slug', $manifest)) {
            $manifest['slug'] = $newSlug;
        }
        // Two themes with the same name in the list would be confusing. Every new built-in theme is
        // named like its folder (Editorial, Storefront, Showcase), so a name equal to the slug is the clash.
        $name = trim((string) ($manifest['name'] ?? ''));
        if (strcasecmp($name, $oldSlug) === 0) {
            $manifest['name'] = $name.' (your copy)';
        }
        // Lets a later restore of a database backup from before the update find this theme again.
        $manifest['renamed_from'] = $oldSlug;
        File::put($path, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
    }

    /** Database rows only: a failed update or Undo puts back the database copy taken before the update. */
    private static function moveReferences(string $old, string $new): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', 'active_theme')->where('value', $old)->update(['value' => $new, 'updated_at' => now()]);
            if (! DB::table('settings')->where('key', 'theme_tokens_'.$new)->exists()) {
                DB::table('settings')->where('key', 'theme_tokens_'.$old)->update(['key' => 'theme_tokens_'.$new, 'updated_at' => now()]);
            }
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
            // File history ("<slug>:templates/home.html") and design history ("<slug>").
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
            if (File::isFile($backups.'/'.$old.'.json')) {
                File::copy($backups.'/'.$old.'.json', $backups.'/'.$new.'.json');
            }
        }
    }
}

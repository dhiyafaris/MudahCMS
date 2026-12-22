<?php

namespace Tests\Feature;

use App\Models\AiApiToken;
use App\Models\Revision;
use App\Models\User;
use App\Support\Cms;
use App\Support\ExtensionSecurityScanner;
use App\Support\ThemeManager;
use App\Support\Update\OwnThemeRescue;
use App\Support\Update\UpdateJournal;
use App\Support\Update\Updater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Works in a throw-away copy of the site folder: the real themes/ and storage/ are never touched. */
class OwnThemeRescueTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private string $themes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/rescue-'.uniqid());
        $this->themes = $this->dir.'/site/themes';
        File::copyDirectory(base_path('themes/starter'), $this->themes.'/starter');
        File::copyDirectory(base_path('themes/editorial'), $this->themes.'/editorial');
        File::copyDirectory(base_path('themes/storefront'), $this->themes.'/storefront');
        config(['cms.themes_path' => $this->themes]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** An updater in the middle of finishing an update, as the migration sees it. */
    private function finishingUpdater(string $status = 'swapped'): Updater
    {
        $updater = new Updater($this->dir.'/site', $this->dir.'/work');
        $updater->useMaintenanceMode = false;
        File::ensureDirectoryExists($this->dir.'/work/rollback/files');
        File::put($this->dir.'/work/state.json', json_encode(['status' => $status]));
        File::put($this->dir.'/work/rollback/moved.json', '[]');
        File::put($this->dir.'/work/rollback/created.json', '[]');

        return $updater;
    }

    /** The undo lists of that update, which is all the migration gets to see. */
    private function journal(): UpdateJournal
    {
        return new UpdateJournal($this->dir.'/site', $this->dir.'/work');
    }

    private function finishingJournal(string $status = 'swapped'): UpdateJournal
    {
        $this->finishingUpdater($status);

        return $this->journal();
    }

    /** The owner's theme as the update moved it aside. */
    private function ownersOldTheme(array $manifest = ['name' => 'Editorial', 'slug' => 'editorial', 'version' => '1.0.0'], string $slug = 'editorial'): string
    {
        $old = $this->dir.'/work/rollback/files/themes/'.$slug;
        File::ensureDirectoryExists($old.'/templates');
        File::ensureDirectoryExists($old.'/assets/css');
        File::put($old.'/theme.json', json_encode($manifest));
        File::put($old.'/templates/layout.html', '<!DOCTYPE html><html><head><title>{{ meta_title }}</title>{{{ slot.head }}}</head><body>{{{ slot.body_start }}}<main>{{{ slot.content }}}</main>{{{ slot.footer_top }}}{{{ slot.body_end }}}</body></html>');
        File::put($old.'/templates/home.html', '<h1>Owner home</h1>');
        foreach (['posts-index', 'post-show', 'page-show'] as $page) {
            File::put($old."/templates/{$page}.html", '<h1>Owner page</h1>');
        }
        File::put($old.'/assets/css/style.css', '.owner{}');

        return $old;
    }

    /**
     * A server that still has v1.1.6's Updater or ThemeManager cached may run this migration with
     * them. Calling anything new on them would make the update fail and roll back.
     */
    public function test_the_rescue_never_calls_code_the_old_updater_request_may_not_have(): void
    {
        foreach ([app_path('Support/Update/OwnThemeRescue.php'), database_path('migrations/2026_12_21_000001_keep_own_themes_named_like_new_built_ins.php')] as $file) {
            $code = File::get($file);
            $this->assertDoesNotMatchRegularExpression('/\$updater|Updater::class|new Updater\b/', $code, basename($file));
            $this->assertStringNotContainsString('isBuiltIn(', $code, basename($file));
            $this->assertStringNotContainsString('BUILT_IN', $code, basename($file));
        }
    }

    public function test_the_lists_of_shipped_files_match_what_ships(): void
    {
        $newBuiltIns = array_values(array_diff(ThemeManager::BUILT_IN, ['starter']));
        $rescued = array_keys(OwnThemeRescue::SHIPPED);
        sort($newBuiltIns);
        sort($rescued);
        $this->assertSame($newBuiltIns, $rescued);
        $this->assertSame(array_keys(OwnThemeRescue::SHIPPED), array_keys(OwnThemeRescue::ADDED_IN));
        foreach (OwnThemeRescue::SHIPPED as $slug => $known) {
            $shipped = [];
            foreach (File::allFiles(base_path('themes/'.$slug), true) as $file) {
                $shipped[] = str_replace('\\', '/', $file->getRelativePathname());
            }
            sort($shipped);
            sort($known);
            $this->assertSame($known, $shipped, $slug);
        }
    }

    public function test_the_update_migration_keeps_both_own_themes_and_undo_removes_both_copies(): void
    {
        $this->seed();
        $updater = $this->finishingUpdater();
        $this->app->instance(UpdateJournal::class, $this->journal());
        $this->ownersOldTheme();
        $this->ownersOldTheme(['name' => 'My shop'], 'storefront');

        (require database_path('migrations/2026_12_21_000001_keep_own_themes_named_like_new_built_ins.php'))->up();

        $this->assertFileExists($this->themes.'/editorial-custom/theme.json');
        $this->assertFileExists($this->themes.'/storefront-custom/theme.json');
        $this->assertSame('My shop', json_decode(File::get($this->themes.'/storefront-custom/theme.json'), true)['name']);

        File::put($this->dir.'/work/state.json', json_encode(['status' => 'done']));
        $updater->undo();
        $this->assertDirectoryDoesNotExist($this->themes.'/editorial-custom');
        $this->assertDirectoryDoesNotExist($this->themes.'/storefront-custom');
    }

    public function test_an_owners_own_storefront_theme_is_kept_too(): void
    {
        $this->seed();
        Cms::setSetting('active_theme', 'storefront', 'design');
        $this->ownersOldTheme(['name' => 'storefront', 'version' => '1.0.0'], 'storefront');

        $this->assertSame('storefront-custom', OwnThemeRescue::keep('storefront', $this->finishingJournal()));
        $this->assertSame('storefront (your copy)', json_decode(File::get($this->themes.'/storefront-custom/theme.json'), true)['name']);
        $this->assertSame('<h1>Owner home</h1>', File::get($this->themes.'/storefront-custom/templates/home.html'));
        Cms::flushMemoryCache();
        $this->assertSame('storefront-custom', Cms::setting('active_theme'));
    }

    public function test_an_owners_own_editorial_theme_is_kept_and_undo_puts_everything_back(): void
    {
        $this->seed();
        $admin = User::query()->where('role', User::ROLE_SUPER_ADMIN)->firstOrFail();
        $updater = $this->finishingUpdater();
        $old = $this->ownersOldTheme();
        // A file the new version does not ship stayed in the live folder.
        $leftover = $this->themes.'/editorial/assets/images/owner-logo.svg';
        File::ensureDirectoryExists(dirname($leftover));
        File::put($leftover, '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $builtInLayout = File::get($this->themes.'/editorial/templates/layout.html');

        Cms::setSetting('active_theme', 'editorial', 'design');
        Cms::setSetting('theme_tokens_editorial', json_encode(['accent_color' => '#123456']), 'design');
        $token = AiApiToken::query()->create([
            'user_id' => $admin->id, 'name' => 'scoped', 'token_hash' => hash('sha256', 'x'), 'token_prefix' => 'mcms_test',
            'abilities' => ['themes:write'], 'theme_slugs' => ['editorial', 'other'],
        ]);
        Revision::record(Revision::TYPE_THEME_FILE, 'editorial:templates/home.html', 'old file', [
            'slug' => 'editorial', 'file' => 'templates/home.html', 'content' => '<h1>Older</h1>',
        ], $admin->id, 20);
        Revision::record(Revision::TYPE_THEME_TOKENS, 'editorial', 'old design', ['slug' => 'editorial', 'tokens' => []], $admin->id, 20);

        $this->assertSame('editorial-custom', OwnThemeRescue::keep('editorial', $this->journal()));

        $new = $this->themes.'/editorial-custom';
        $this->assertSame('<h1>Owner home</h1>', File::get($new.'/templates/home.html'));
        $this->assertFileExists($new.'/assets/images/owner-logo.svg');
        $manifest = json_decode(File::get($new.'/theme.json'), true);
        $this->assertSame(['editorial-custom', 'Editorial (your copy)'], [$manifest['slug'], $manifest['name']]);
        $scan = ExtensionSecurityScanner::validateThemeDirectory($new);
        $this->assertTrue($scan['valid'], implode(' | ', $scan['errors']));

        // The extra file left the read-only built-in folder; the built-in files themselves are untouched.
        $this->assertFileDoesNotExist($leftover);
        $this->assertSame($builtInLayout, File::get($this->themes.'/editorial/templates/layout.html'));

        Cms::flushMemoryCache();
        $this->assertSame('editorial-custom', Cms::setting('active_theme'));
        $this->assertSame(json_encode(['accent_color' => '#123456']), Cms::setting('theme_tokens_editorial-custom'));
        $this->assertFalse(DB::table('settings')->where('key', 'theme_tokens_editorial')->exists());
        $this->assertSame(['editorial-custom', 'other'], $token->fresh()->theme_slugs);
        $this->assertSame(0, Revision::query()->where('resource_key', 'like', 'editorial%')->where('resource_key', 'not like', 'editorial-custom%')->count());
        $this->assertSame('editorial-custom', Revision::query()->where('resource_type', Revision::TYPE_THEME_TOKENS)->firstOrFail()->payload['slug']);

        // "Undo last update": the copy is removed and the owner's extra file goes back where it was.
        File::put($this->dir.'/work/state.json', json_encode(['status' => 'done']));
        $updater->undo();
        $this->assertDirectoryDoesNotExist($new);
        $this->assertFileExists($leftover);
        $this->assertSame('<h1>Owner home</h1>', File::get($this->themes.'/editorial/templates/home.html'));
        $this->assertDirectoryDoesNotExist($old);
    }

    public function test_undo_puts_back_an_owners_file_in_a_folder_the_update_filled(): void
    {
        $this->seed();
        // As a real update leaves it: the owner's files moved aside, the built-in's files created.
        $moved = ['themes/editorial/theme.json', 'themes/editorial/templates/layout.html', 'themes/editorial/assets/css/style.css'];
        $this->ownersOldTheme();
        $created = [];
        foreach (File::allFiles($this->themes.'/editorial') as $file) {
            $rel = 'themes/editorial/'.str_replace('\\', '/', $file->getRelativePathname());
            if (! in_array($rel, $moved, true)) {
                $created[] = $rel;
            }
        }
        $updater = $this->finishingUpdater();
        File::put($this->dir.'/work/rollback/moved.json', json_encode($moved));
        File::put($this->dir.'/work/rollback/created.json', json_encode($created));
        // The owner's own font sits in a folder that otherwise holds only the built-in's fonts.
        $ownerFont = $this->themes.'/editorial/assets/fonts/owner.woff2';
        File::put($ownerFont, 'font');
        // A public copy of the built-in's files, made while the update was live.
        $publicCss = $this->dir.'/site/public/theme-assets/editorial/css/style.css';
        File::ensureDirectoryExists(dirname($publicCss));
        File::put($publicCss, '.built-in{}');

        $this->assertSame('editorial-custom', OwnThemeRescue::keep('editorial', $this->journal()));
        $this->assertFileDoesNotExist($ownerFont);

        File::put($this->dir.'/work/state.json', json_encode(['status' => 'done']));
        $updater->undo();
        $this->assertSame('font', File::get($ownerFont));
        $this->assertSame('.owner{}', File::get($this->themes.'/editorial/assets/css/style.css'));
        $this->assertFileDoesNotExist($this->themes.'/editorial/assets/fonts/literata-latin.woff2');
        $this->assertDirectoryDoesNotExist($this->themes.'/editorial-custom');
        // The public copy is made again from the owner's restored files, not the built-in's.
        $this->assertSame('.owner{}', File::get($publicCss));
        $this->assertSame('font', File::get($this->dir.'/site/public/theme-assets/editorial/fonts/owner.woff2'));
    }

    public function test_restoring_a_backup_from_before_the_update_finds_the_kept_theme_again(): void
    {
        $this->seed();
        $this->ownersOldTheme();
        Cms::setSetting('active_theme', 'editorial', 'design');
        Cms::setSetting('theme_tokens_editorial', json_encode(['accent_color' => '#123456']), 'design');
        $this->assertSame('editorial-custom', OwnThemeRescue::keep('editorial', $this->finishingJournal()));

        // A database backup from before the update comes back: it still points at "editorial".
        DB::table('settings')->where('key', 'theme_tokens_editorial-custom')->update(['key' => 'theme_tokens_editorial']);
        Cms::setSetting('active_theme', 'editorial', 'design');

        // Its database update runs again, with no update in progress.
        $this->assertSame('editorial-custom', OwnThemeRescue::keep('editorial', $this->finishingJournal('done')));
        Cms::flushMemoryCache();
        $this->assertSame('editorial-custom', Cms::setting('active_theme'));
        $this->assertSame(json_encode(['accent_color' => '#123456']), Cms::setting('theme_tokens_editorial-custom'));
        $this->assertFileExists($this->themes.'/editorial/assets/fonts/literata-latin.woff2');
    }

    public function test_undo_puts_every_file_back_even_when_its_lists_are_damaged(): void
    {
        $this->seed();
        $this->ownersOldTheme();
        $updater = $this->finishingUpdater();
        $extra = $this->themes.'/editorial/assets/fonts/owner.woff2';
        File::put($extra, 'font');
        OwnThemeRescue::keep('editorial', $this->journal());
        File::put($this->dir.'/work/rollback/moved.json', '');
        File::put($this->dir.'/work/rollback/created.json', '["themes/edi');
        File::put($this->dir.'/work/rollback/rescued.json', '');

        File::put($this->dir.'/work/state.json', json_encode(['status' => 'done']));
        $this->assertSame('undone', $updater->undo()['status']);
        $this->assertSame('<h1>Owner home</h1>', File::get($this->themes.'/editorial/templates/home.html'));
        $this->assertSame('font', File::get($extra));
        $this->assertDirectoryDoesNotExist($this->themes.'/editorial-custom');
    }

    public function test_a_file_name_that_is_not_utf8_does_not_empty_the_lists(): void
    {
        $this->finishingUpdater();
        $this->journal()->addedDuringFinish([$this->themes.'/x/ok.css', $this->themes."/x/caf\xe9.jpg"]);
        $this->assertSame('themes/x/ok.css', UpdateJournal::readJson($this->dir.'/work/rollback/created.json')[0]);
        $this->assertStringContainsString("C themes/x/caf\xe9.jpg\n", File::get($this->dir.'/work/rollback/journal.txt'));

        // A line break in a name could smuggle another path into the journal.
        $this->expectException(\RuntimeException::class);
        $this->journal()->addedDuringFinish([$this->themes."/x/a\nC .env"]);
    }

    public function test_a_rescue_stopped_half_way_starts_again_under_the_same_name_and_undo_leaves_nothing(): void
    {
        $this->seed();
        $this->ownersOldTheme();
        $updater = $this->finishingUpdater();
        $this->assertSame('editorial-custom', OwnThemeRescue::keep('editorial', $this->journal()));
        $this->assertTrue($this->journal()->rescues()['editorial']['done']);
        $this->assertSame('editorial-custom', OwnThemeRescue::keep('editorial', $this->journal()));
        $this->assertDirectoryDoesNotExist($this->themes.'/editorial-custom-2');

        // Something added to the theme after the update goes too, or a broken theme would stay behind.
        File::put($this->themes.'/editorial-custom/templates/later.html', 'x');
        File::put($this->dir.'/work/state.json', json_encode(['status' => 'done']));
        $updater->undo();
        $this->assertDirectoryDoesNotExist($this->themes.'/editorial-custom');
    }

    public function test_an_update_after_undo_and_a_newer_backup_still_keeps_the_theme(): void
    {
        $this->seed();
        $this->ownersOldTheme();
        // The backup was made after the first update: it already uses the new name.
        Cms::setSetting('active_theme', 'editorial-custom', 'design');
        Cms::setSetting('theme_tokens_editorial-custom', json_encode(['accent_color' => '#123456']), 'design');
        $updater = $this->finishingUpdater();
        $updater->healthCheck = fn () => true;
        File::put($this->dir.'/work/state.json', json_encode(['status' => 'swapped', 'from' => '1.1.6', 'to' => '1.1.7']));

        $this->assertSame('done', $updater->step()['status']);
        $this->assertSame('<h1>Owner home</h1>', File::get($this->themes.'/editorial-custom/templates/home.html'));
        Cms::flushMemoryCache();
        $this->assertSame('editorial-custom', Cms::setting('active_theme'));
    }

    public function test_a_later_update_never_mistakes_the_built_in_theme_for_the_owners(): void
    {
        $this->seed();
        $this->ownersOldTheme();
        $updater = $this->finishingUpdater();
        $updater->healthCheck = fn () => true;
        File::put($this->dir.'/work/state.json', json_encode(['status' => 'swapped', 'from' => '1.1.7', 'to' => '1.1.8']));

        $this->assertSame('done', $updater->step()['status']);
        $this->assertDirectoryDoesNotExist($this->themes.'/editorial-custom');
    }

    public function test_a_restored_backup_goes_to_the_kept_theme_not_to_a_copy_of_it(): void
    {
        $this->seed();
        $this->ownersOldTheme();
        OwnThemeRescue::keep('editorial', $this->finishingJournal());
        // Sorted before "editorial-custom", and carrying the same note as an older copy would.
        File::copyDirectory($this->themes.'/editorial-custom', $this->themes.'/client-a');
        $this->assertTrue(ThemeManager::duplicate('editorial-custom', 'client-b', 'Client B')['ok']);
        $this->assertArrayNotHasKey('renamed_from', json_decode(File::get($this->themes.'/client-b/theme.json'), true));
        File::deleteDirectory(public_path('theme-assets/client-b'));

        // Not active and never customised, but it has file history.
        Revision::record(Revision::TYPE_THEME_FILE, 'editorial:templates/home.html', 'old file', ['slug' => 'editorial'], null, 20);
        $this->assertSame('editorial-custom', OwnThemeRescue::keep('editorial', $this->finishingJournal('done')));
        $this->assertTrue(Revision::query()->where('resource_key', 'editorial-custom:templates/home.html')->exists());
    }

    public function test_a_taken_name_gets_a_number(): void
    {
        $this->seed();
        File::ensureDirectoryExists($this->themes.'/editorial-custom');
        Cms::setSetting('theme_tokens_editorial-custom-2', '{}', 'design');
        $updater = $this->finishingUpdater();
        $this->ownersOldTheme(['name' => 'Mine']);

        $this->assertSame('editorial-custom-3', OwnThemeRescue::keep('editorial', $this->journal()));
        $this->assertSame('Mine', json_decode(File::get($this->themes.'/editorial-custom-3/theme.json'), true)['name']);
    }

    public function test_nothing_happens_outside_an_update_or_without_an_old_copy(): void
    {
        $this->seed();
        $this->ownersOldTheme();
        $this->assertNull(OwnThemeRescue::keep('editorial', $this->finishingJournal('done')));

        $updater = $this->finishingUpdater();
        File::deleteDirectory($this->dir.'/work/rollback/files/themes');
        $this->assertNull(OwnThemeRescue::keep('editorial', $this->journal()));
        $this->assertDirectoryDoesNotExist($this->themes.'/editorial-custom');
        $this->assertSame('[]', File::get($this->dir.'/work/rollback/created.json'));
    }
}

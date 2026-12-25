<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Cms;
use App\Support\Update\UpdateChecker;
use App\Support\Update\UpdatePackage;
use App\Support\Update\Updater;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/**
 * One-click updates run against a throwaway "site" folder and a real SQLite file, never the
 * project itself, and with Laravel's maintenance mode switched off.
 */
class OneClickUpdateTest extends TestCase
{
    private string $dir;

    private string $dbFile;

    private User $admin;

    /** @var \OpenSSLAsymmetricKey */
    private $privateKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('framework/testing/update-'.uniqid());
        File::ensureDirectoryExists($this->dir.'/site');

        $this->dbFile = $this->dir.'/database.sqlite';
        touch($this->dbFile);
        config(['database.connections.sqlite.database' => $this->dbFile]);
        DB::purge('sqlite');
        Artisan::call('migrate:fresh', ['--force' => true, '--seed' => true]);
        Cms::flushMemoryCache();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();

        // A signing key made for this test only.
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $key = @openssl_pkey_new($options)
            ?: @openssl_pkey_new($options + ['config' => dirname(PHP_BINARY).'/extras/ssl/openssl.cnf']);
        $this->assertNotFalse($key, 'OpenSSL could not create a test key.');
        $this->privateKey = $key;
        File::put($this->dir.'/public.pem', openssl_pkey_get_details($key)['key']);
        config(['cms.update_public_key' => $this->dir.'/public.pem']);
        Cache::forget('mudah-update-latest');
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        File::deleteDirectory($this->dir);
        File::deleteDirectory(storage_path('app/private/update'));
        parent::tearDown();
    }

    private function updater(bool $healthy = true): Updater
    {
        $updater = new Updater($this->dir.'/site', $this->dir.'/work');
        $updater->useMaintenanceMode = false;
        $updater->healthCheck = fn () => $healthy;

        return $updater;
    }

    /** @param array<string, string> $files */
    private function makeZip(array $files, string $version = '9.9.9'): string
    {
        $files += [
            'config/cms.php' => "<?php return ['version' => '{$version}'];",
            'composer.json' => '{"require":{"php":"^8.3"}}',
            'vendor/autoload.php' => '<?php // new autoload',
            'public/index.php' => '<?php // new index',
        ];
        $path = $this->dir.'/package-'.uniqid().'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    }

    private function sign(string $path): string
    {
        openssl_sign((string) file_get_contents($path), $signature, $this->privateKey, OPENSSL_ALGO_SHA256);

        return $signature;
    }

    private function seedSite(): void
    {
        foreach (['config/cms.php' => '<?php // old config', 'vendor/autoload.php' => '<?php // old autoload',
            'public/index.php' => '<?php // old index', 'app/Kept.php' => '<?php // untouched'] as $rel => $content) {
            File::ensureDirectoryExists(dirname($this->dir.'/site/'.$rel));
            File::put($this->dir.'/site/'.$rel, $content);
        }
    }

    private function runToEnd(Updater $updater): array
    {
        for ($i = 0; $i < 50; $i++) {
            $state = $updater->step();
            if (in_array($state['status'], ['done', 'failed'], true)) {
                return $state;
            }
        }
        $this->fail('The update never finished.');
    }

    public function test_release_check_only_offers_newer_signed_releases_from_this_repository(): void
    {
        $repo = 'dhiyafaris/MudahCMS';
        $asset = fn (string $name, string $owner = 'dhiyafaris/MudahCMS') => ['name' => $name, 'size' => 5000, 'browser_download_url' => "https://github.com/{$owner}/releases/download/v9.9.9/{$name}"];

        $good = UpdateChecker::parse(['tag_name' => 'v9.9.9', 'assets' => [$asset('mudah-cms-9.9.9-upgrade.zip'), $asset('mudah-cms-9.9.9-upgrade.zip.sig')]], $repo);
        $this->assertSame('9.9.9', $good['version']);
        $this->assertNotNull($good['sig_url']);

        $this->assertArrayHasKey('error', UpdateChecker::parse(['tag_name' => 'v9.9.9', 'prerelease' => true, 'assets' => [$asset('mudah-cms-9.9.9-upgrade.zip')]], $repo));
        $this->assertArrayHasKey('error', UpdateChecker::parse(['tag_name' => 'latest', 'assets' => []], $repo));
        // A ZIP hosted anywhere but this repository's releases is ignored.
        $this->assertArrayHasKey('error', UpdateChecker::parse(['tag_name' => 'v9.9.9', 'assets' => [$asset('mudah-cms-9.9.9-upgrade.zip', 'someone/else')]], $repo));

        $tag = '9.9.9';
        Http::fake(['api.github.com/*' => function () use (&$tag, $asset) {
            return Http::response(['tag_name' => 'v'.$tag, 'assets' => [$asset("mudah-cms-{$tag}-upgrade.zip")]]);
        }]);
        $this->assertSame('9.9.9', UpdateChecker::available()['version']);

        $tag = '1.0.0';
        UpdateChecker::latest(refresh: true);
        $this->assertNull(UpdateChecker::available(), 'An older release is never offered.');
    }

    public function test_only_genuine_safe_upgrade_zips_are_accepted(): void
    {
        $zip = $this->makeZip(['app/New.php' => '<?php // new']);
        $this->assertTrue(UpdatePackage::verifySignature($zip, $this->sign($zip)));

        $tampered = $this->makeZip(['app/New.php' => '<?php // evil']);
        $this->assertFalse(UpdatePackage::verifySignature($tampered, $this->sign($zip)), 'A signature for another file is refused.');
        $this->assertFalse(UpdatePackage::verifySignature($zip, ''));

        $this->assertContains('app/New.php', UpdatePackage::inspect($zip, '9.9.9'));

        $refused = [
            'wrong version' => [$this->makeZip([], '9.9.8'), '9.9.9'],
            'path escape' => [$this->makeZip(['../evil.php' => 'x']), '9.9.9'],
            'site settings' => [$this->makeZip(['.env' => 'APP_KEY=stolen']), '9.9.9'],
            'database' => [$this->makeZip(['database/database.sqlite' => 'x']), '9.9.9'],
            'uploads' => [$this->makeZip(['public/uploads/photo.php' => 'x']), '9.9.9'],
            'newer PHP' => [$this->makeZip(['composer.json' => '{"require":{"php":"^99.0"}}']), '9.9.9'],
        ];
        foreach ($refused as $why => [$path, $version]) {
            try {
                UpdatePackage::inspect($path, $version);
                $this->fail("A ZIP with {$why} was accepted.");
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_update_needs_a_fresh_full_backup_by_the_same_admin(): void
    {
        $updater = $this->updater();
        $release = ['version' => '9.9.9', 'zip_url' => 'https://github.com/x', 'sig_url' => 'https://github.com/x.sig'];

        $this->expectExceptionMessage(__('cms.update.backup_first'));
        try {
            $updater->start($release, $this->admin->id);
        } finally {
            $updater->recordBackup($this->admin->id);
            $this->assertTrue($updater->backupFresh($this->admin->id));
            $this->assertFalse($updater->backupFresh($this->admin->id + 1), 'Another admin\'s backup does not count.');
            $this->travel(31)->minutes();
            $this->assertFalse($updater->backupFresh($this->admin->id), 'A backup older than 30 minutes does not count.');
        }
    }

    public function test_update_installs_new_files_runs_database_updates_and_can_be_undone(): void
    {
        $this->seedSite();
        $updater = $this->updater();
        $updater->recordBackup($this->admin->id);
        $updater->prepare($this->makeZip(['app/New.php' => '<?php // brand new']), '9.9.9', $this->admin->id);

        $state = $this->runToEnd($updater);
        $this->assertSame('done', $state['status']);
        $this->assertStringContainsString('new autoload', File::get($this->dir.'/site/vendor/autoload.php'));
        $this->assertFileExists($this->dir.'/site/app/New.php');
        $this->assertStringContainsString('untouched', File::get($this->dir.'/site/app/Kept.php'));
        $this->assertDirectoryDoesNotExist($this->dir.'/work/staging');
        $this->assertFalse($updater->backupFresh($this->admin->id), 'The next update needs a new backup.');
        $this->assertTrue($updater->canUndo());

        // A stray extra step (a retry, a second tab) changes nothing: it must never undo a good update.
        $this->assertSame('done', $updater->step()['status']);
        $this->assertStringContainsString('new autoload', File::get($this->dir.'/site/vendor/autoload.php'));
        $this->assertTrue($updater->canUndo());

        // Content added after the update is lost on undo, as the page warns.
        DB::table('settings')->insert(['key' => 'after_update', 'value' => '1', 'group' => 'general']);
        // A page template compiled by the new version must not outlive the undo.
        File::ensureDirectoryExists($this->dir.'/site/storage/framework/views');
        File::put($this->dir.'/site/storage/framework/views/compiled.php', '<?php // new version');
        File::put($this->dir.'/site/storage/framework/views/.gitignore', '*');

        $state = $updater->undo();
        $this->assertSame('undone', $state['status']);
        $this->assertFileDoesNotExist($this->dir.'/site/storage/framework/views/compiled.php');
        $this->assertFileExists($this->dir.'/site/storage/framework/views/.gitignore');
        $this->assertStringContainsString('old autoload', File::get($this->dir.'/site/vendor/autoload.php'));
        $this->assertFileDoesNotExist($this->dir.'/site/app/New.php');
        $this->assertFalse(DB::table('settings')->where('key', 'after_update')->exists());
        $this->assertFalse($updater->canUndo());
    }

    public function test_a_step_already_running_in_another_request_is_not_run_twice(): void
    {
        $this->seedSite();
        $updater = $this->updater();
        $updater->recordBackup($this->admin->id);
        $updater->prepare($this->makeZip([]), '9.9.9', $this->admin->id);

        // Another request holds the step lock.
        $held = fopen($this->dir.'/work/step.lock', 'c');
        $this->assertTrue(flock($held, LOCK_EX | LOCK_NB));
        try {
            $this->assertSame('ready', $updater->step()['status'], 'The waiting request only reports progress.');
            $this->assertSame(0, $updater->state()['staged']);
        } finally {
            flock($held, LOCK_UN);
            fclose($held);
        }
        $this->assertSame('staged', $updater->step()['status'], 'Once free, the step runs (one small batch here).');
    }

    public function test_a_version_that_does_not_start_is_put_back_automatically(): void
    {
        $this->seedSite();
        $updater = $this->updater();
        $calls = 0;
        // The site answers before the swap, then the new version fails its check.
        $updater->healthCheck = function () use (&$calls) {
            return ++$calls === 1;
        };
        $updater->recordBackup($this->admin->id);
        $updater->prepare($this->makeZip(['app/New.php' => '<?php // broken']), '9.9.9', $this->admin->id);

        $state = $this->runToEnd($updater);
        $this->assertSame('failed', $state['status']);
        $this->assertStringContainsString('9.9.9', $state['error']);
        $this->assertStringContainsString('old autoload', File::get($this->dir.'/site/vendor/autoload.php'));
        $this->assertStringContainsString('old index', File::get($this->dir.'/site/public/index.php'));
        $this->assertFileDoesNotExist($this->dir.'/site/app/New.php');
        $this->assertFalse($updater->busy());
        $this->assertFalse($updater->canUndo());
    }

    public function test_the_full_backup_and_host_check_show_even_with_no_update_out(): void
    {
        $current = (string) config('cms.version');
        Http::fake(['api.github.com/*' => Http::response(['tag_name' => 'v'.$current, 'assets' => [
            ['name' => "mudah-cms-{$current}-upgrade.zip", 'size' => 5000, 'browser_download_url' => "https://github.com/dhiyafaris/MudahCMS/releases/download/v{$current}/mudah-cms-{$current}-upgrade.zip"],
        ]])]);

        $page = $this->actingAs($this->admin)->get(route('admin.system.index'))->assertOk();
        $page->assertSee(__('cms.update.up_to_date'));
        $page->assertSee(__('cms.update.backup_title'))->assertSee(__('cms.update.full_backup_btn'));
        $page->assertDontSee(__('cms.update.step1_title'))->assertDontSee(__('cms.update.step2_title'));

        // The host check is shown either way: ready, or the reasons it is not.
        $problems = app(Updater::class)->preflight(10 * 1024 * 1024, checkLoopback: false);
        $problems === []
            ? $page->assertSee(__('cms.update.host_ready'))
            : $page->assertSee(__('cms.update.manual_title'));
    }

    public function test_system_page_and_endpoints_guard_the_update(): void
    {
        Http::fake(['api.github.com/*' => Http::response(['tag_name' => 'v9.9.9', 'assets' => [
            ['name' => 'mudah-cms-9.9.9-upgrade.zip', 'size' => 5000, 'browser_download_url' => 'https://github.com/dhiyafaris/MudahCMS/releases/download/v9.9.9/mudah-cms-9.9.9-upgrade.zip'],
        ]])]);

        $page = $this->actingAs($this->admin)->get(route('admin.system.index'))->assertOk();
        $page->assertSee(__('cms.update.available', ['version' => '9.9.9']));
        $page->assertSee(__('cms.update.full_backup_btn'));

        // Editors never reach the update tools.
        $editor = User::where('email', 'client@example.com')->firstOrFail();
        $this->actingAs($editor)->post(route('admin.system.update.full-backup'), ['current_password' => 'password'])->assertForbidden();

        // Wrong password: no backup, Update still locked.
        $this->actingAs($this->admin)->post(route('admin.system.update.full-backup'), ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertFalse(app(Updater::class)->backupFresh($this->admin->id));

        $download = $this->actingAs($this->admin)->post(route('admin.system.update.full-backup'), ['current_password' => 'password', 'download_token' => 'abc12345xyz']);
        $download->assertOk();
        // The page watches for this cookie to know the download started, then refreshes itself.
        $download->assertPlainCookie('mc_backup_ready', 'abc12345xyz');
        $zip = new ZipArchive;
        $copy = (string) tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($copy, $download->streamedContent());
        $download->assertHeader('Content-Length', (string) filesize($copy));
        $this->assertTrue($zip->open($copy) === true);
        $this->assertNotFalse($zip->locateName('database/database.sqlite'));
        $this->assertNotFalse($zip->locateName('RESTORE.txt'));
        $zip->close();
        unlink($copy);
        $this->assertTrue(app(Updater::class)->backupFresh($this->admin->id));

        // Without the tick, or with a wrong password, nothing starts.
        $this->actingAs($this->admin)->postJson(route('admin.system.update.start'), ['current_password' => 'password'])
            ->assertStatus(422)->assertJson(['error' => __('cms.update.tick_backup')]);
        $this->actingAs($this->admin)->postJson(route('admin.system.update.start'), ['current_password' => 'wrong', 'backup_saved' => 1])
            ->assertStatus(422);
        // This release has no signature file, so it cannot be installed with one click.
        $this->actingAs($this->admin)->postJson(route('admin.system.update.start'), ['current_password' => 'password', 'backup_saved' => 1])
            ->assertStatus(422);
        $this->assertFalse(app(Updater::class)->busy());
    }

    public function test_preflight_explains_why_one_click_is_not_possible(): void
    {
        config(['cms.update_public_key' => $this->dir.'/missing.pem']);
        $this->assertContains(__('cms.update.need_signing'), $this->updater()->preflight(1000, checkLoopback: false));

        File::ensureDirectoryExists($this->dir.'/site');
        $this->assertContains(__('cms.update.need_write', ['folder' => 'app']), $this->updater()->preflight(1000, checkLoopback: false));
    }

    public function test_a_swap_killed_part_way_puts_back_exactly_what_moved(): void
    {
        $this->seedSite();
        $updater = $this->updater();
        $updater->recordBackup($this->admin->id);
        $updater->prepare($this->makeZip(['app/New.php' => '<?php // brand new']), '9.9.9', $this->admin->id);
        $this->assertNotSame('', (string) ($updater->state()['secret'] ?? ''), 'The bypass secret exists before any file moves.');
        while ($updater->state()['status'] !== 'staged') {
            $updater->step();
        }

        // What a swap request killed by the host leaves behind: two files swapped, one old file
        // moved aside without its new copy, the rest untouched, and no moved.json.
        $site = $this->dir.'/site';
        $work = $this->dir.'/work';
        $journal = [];
        foreach (['config/cms.php', 'vendor/autoload.php'] as $rel) {
            File::ensureDirectoryExists(dirname($work.'/rollback/files/'.$rel));
            rename($site.'/'.$rel, $work.'/rollback/files/'.$rel);
            rename($work.'/staging/'.$rel, $site.'/'.$rel);
            $journal[] = 'M '.$rel;
        }
        File::ensureDirectoryExists(dirname($work.'/rollback/files/public/index.php'));
        rename($site.'/public/index.php', $work.'/rollback/files/public/index.php');
        $journal[] = 'M public/index.php';
        File::put($work.'/rollback/journal.txt', implode("\n", $journal)."\n");
        $state = $updater->state();
        $state['status'] = 'swapping';
        File::put($work.'/state.json', json_encode($state));

        $state = $updater->step();

        $this->assertSame('failed', $state['status']);
        $this->assertSame(__('cms.update.interrupted'), $state['error']);
        $this->assertSame('<?php // old config', File::get($site.'/config/cms.php'));
        $this->assertSame('<?php // old autoload', File::get($site.'/vendor/autoload.php'));
        $this->assertSame('<?php // old index', File::get($site.'/public/index.php'));
        $this->assertFileDoesNotExist($site.'/app/New.php');
        $this->assertFalse($updater->busy());
    }

    public function test_an_undo_the_host_stopped_can_be_finished_from_the_same_browser(): void
    {
        $this->seedSite();
        $updater = $this->updater();
        $updater->recordBackup($this->admin->id);
        $updater->prepare($this->makeZip(['app/New.php' => '<?php // brand new']), '9.9.9', $this->admin->id);
        $this->assertSame('done', $this->runToEnd($updater)['status']);

        // Opening the page with the Undo button gives this browser the way in.
        $this->app->instance(Updater::class, $updater);
        $this->actingAs($this->admin)->get(route('admin.system.index'))->assertOk()
            ->assertCookie('laravel_maintenance', null, false)->assertSee(__('cms.update.undo_btn'));
        $this->assertSame($updater->undoSecret(), $updater->undoSecret());

        // Killed after one file went back: the rest still does.
        rename($this->dir.'/work/rollback/files/config/cms.php', $this->dir.'/site/config/cms.php');
        $this->assertTrue($updater->canUndo());
        $this->assertSame('undone', $updater->undo()['status']);
        $this->assertSame('<?php // old config', File::get($this->dir.'/site/config/cms.php'));
        $this->assertSame('<?php // old index', File::get($this->dir.'/site/public/index.php'));
    }

    public function test_undo_deletes_the_new_files_only_after_the_old_code_is_back(): void
    {
        $this->seedSite();
        File::ensureDirectoryExists($this->dir.'/site/app');
        File::put($this->dir.'/site/app/Old.php', '<?php // old');
        $updater = $this->updater();
        $updater->recordBackup($this->admin->id);
        $updater->prepare($this->makeZip(['app/Old.php' => '<?php // new', 'app/New.php' => '<?php // brand new']), '9.9.9', $this->admin->id);
        $this->assertSame('done', $this->runToEnd($updater)['status']);

        // The host may stop Undo at any of these moments: the new code must still be complete.
        $files = new class($this->dir.'/site') extends Filesystem
        {
            public array $seen = [];

            public function __construct(private string $site) {}

            public function ensureDirectoryExists($path, $mode = 0755, $recursive = true)
            {
                [$path, $site] = str_replace('\\', '/', [$path, $this->site]);
                if (str_starts_with($path, $site)) {
                    $this->seen[] = [substr($path, strlen($site) + 1), is_file($this->site.'/app/New.php')];
                }
                parent::ensureDirectoryExists($path, $mode, $recursive);
            }
        };
        File::swap($files);
        $this->assertSame('undone', $updater->undo()['status']);

        $this->assertNotEmpty($files->seen);
        $this->assertNotContains(false, array_column($files->seen, 1));
        $this->assertContains(last($files->seen)[0], ['app', 'config']);
        $this->assertFileDoesNotExist($this->dir.'/site/app/New.php');
        $this->assertSame('<?php // old', File::get($this->dir.'/site/app/Old.php'));
    }

    public function test_a_file_that_cannot_go_back_does_not_stop_the_database_and_can_be_tried_again(): void
    {
        $this->seedSite();
        $updater = $this->updater();
        $updater->recordBackup($this->admin->id);
        $updater->prepare($this->makeZip([]), '9.9.9', $this->admin->id);
        while ($updater->state()['status'] !== 'swapped') {
            $updater->step();
        }
        // A folder in the way of one old file, and a new version that does not start.
        $blocked = $this->dir.'/site/public/index.php';
        File::delete($blocked);
        File::ensureDirectoryExists($blocked.'/in-the-way');
        DB::table('settings')->insert(['key' => 'during_update', 'value' => '1', 'group' => 'general']);
        $updater->healthCheck = fn () => false;

        $state = $updater->step();
        $this->assertSame('failed', $state['status']);
        $this->assertTrue($state['restore_pending']);
        $this->assertStringContainsString('public/index.php', $state['error']);
        $this->assertSame('<?php // old config', File::get($this->dir.'/site/config/cms.php'));
        $this->assertFalse(DB::table('settings')->where('key', 'during_update')->exists());

        // A new update would delete the only copy of that file, so it has to wait.
        $updater->recordBackup($this->admin->id);
        try {
            $updater->start(['version' => '9.9.9', 'zip_url' => 'x', 'sig_url' => 'x'], $this->admin->id);
            $this->fail('A new update started.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('cms.update.retry_first'), $e->getMessage());
        }
        $this->app->instance(Updater::class, $updater);
        $this->actingAs($this->admin)->get(route('admin.system.index'))->assertOk()->assertSee(__('cms.update.retry_btn'));

        // The second try brings the file back and leaves what was saved in between.
        File::deleteDirectory($blocked);
        DB::table('settings')->insert(['key' => 'order_since', 'value' => '1', 'group' => 'general']);
        $this->assertSame('undone', $updater->undo()['status']);
        $this->assertSame('<?php // old index', File::get($blocked));
        $this->assertTrue(DB::table('settings')->where('key', 'order_since')->exists());
        $this->assertFalse($updater->restorePending());
    }

    public function test_an_unfinished_undo_puts_back_what_it_can_and_blocks_a_new_update(): void
    {
        $this->seedSite();
        $updater = $this->updater();
        $updater->recordBackup($this->admin->id);
        $updater->prepare($this->makeZip([]), '9.9.9', $this->admin->id);
        $this->assertSame('done', $this->runToEnd($updater)['status']);
        DB::table('settings')->insert(['key' => 'after_update', 'value' => '1', 'group' => 'general']);

        // A file where a folder has to be: the folder can't be made again.
        $public = $this->dir.'/site/public';
        File::deleteDirectory($public);
        File::put($public, 'in the way');
        try {
            $updater->undo();
            $this->fail('Undo said it was finished.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('public/index.php', $e->getMessage());
        }
        $this->assertSame('<?php // old config', File::get($this->dir.'/site/config/cms.php'));
        $this->assertFalse(DB::table('settings')->where('key', 'after_update')->exists());

        // The undo copy holds the only old index.php, so a new update has to wait.
        $this->assertTrue($updater->restorePending());
        $updater->recordBackup($this->admin->id);
        try {
            $updater->start(['version' => '9.9.9', 'zip_url' => 'x', 'sig_url' => 'x'], $this->admin->id);
            $this->fail('A new update started.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('cms.update.retry_first'), $e->getMessage());
        }
        $this->app->instance(Updater::class, $updater);
        $this->actingAs($this->admin)->get(route('admin.system.index'))->assertOk()
            ->assertSee(__('cms.update.undo_unfinished', ['version' => $updater->state()['from']]))
            ->assertSee(__('cms.update.retry_btn'));

        File::delete($public);
        $this->assertSame('undone', $updater->undo()['status']);
        $this->assertSame('<?php // old index', File::get($public.'/index.php'));
        $this->assertFalse($updater->restorePending());
    }

    public function test_a_second_undo_never_restores_the_old_database_again(): void
    {
        $this->seedSite();
        $updater = $this->updater();
        $updater->recordBackup($this->admin->id);
        $updater->prepare($this->makeZip([]), '9.9.9', $this->admin->id);
        $this->assertSame('done', $this->runToEnd($updater)['status']);

        // One old file can't go back, and the used database copy can't be renamed.
        $blocked = $this->dir.'/site/public/index.php';
        File::delete($blocked);
        File::ensureDirectoryExists($blocked.'/in-the-way');
        File::ensureDirectoryExists($this->dir.'/work/rollback/database.sqlite.restored/in-the-way');
        $this->app->instance(Updater::class, $updater);
        $this->actingAs($this->admin)->post(route('admin.system.update.undo'), ['current_password' => 'password'])->assertSessionHasErrors('update');
        $this->assertDatabaseHas('security_logs', ['event' => 'update_undo_failed']);
        $this->assertFileExists($this->dir.'/work/rollback/database.sqlite');

        DB::table('settings')->insert(['key' => 'order_since', 'value' => '1', 'group' => 'general']);
        File::deleteDirectory($blocked);
        $this->assertSame('undone', $updater->undo()['status']);
        $this->assertTrue(DB::table('settings')->where('key', 'order_since')->exists());
        $this->assertArrayNotHasKey('database_restored', $updater->state());
    }

    public function test_a_failed_download_keeps_the_previous_undo(): void
    {
        $this->seedSite();
        $updater = $this->updater();
        $updater->recordBackup($this->admin->id);
        $updater->prepare($this->makeZip([]), '9.9.9', $this->admin->id);
        $this->assertSame('done', $this->runToEnd($updater)['status']);

        Http::fake(['*' => Http::response('gone', 500)]);
        $updater->recordBackup($this->admin->id);
        try {
            $updater->start(['version' => '9.9.10', 'zip_url' => 'https://github.com/x', 'sig_url' => 'https://github.com/x.sig'], $this->admin->id);
            $this->fail('The update started.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('cms.update.download_failed'), $e->getMessage());
        }
        $this->assertTrue($updater->canUndo());
        $this->assertSame('undone', $updater->undo()['status']);
        $this->assertSame('<?php // old index', File::get($this->dir.'/site/public/index.php'));
    }

    public function test_an_undo_that_cannot_be_noted_down_never_closes_the_site(): void
    {
        $this->seedSite();
        $updater = $this->updater();
        $updater->recordBackup($this->admin->id);
        $updater->prepare($this->makeZip([]), '9.9.9', $this->admin->id);
        $this->assertSame('done', $this->runToEnd($updater)['status']);
        $updater->undoSecret();

        // As on a full disk: the state can't be written.
        File::ensureDirectoryExists($this->dir.'/work/state.json.tmp');
        $updater->useMaintenanceMode = true;
        $artisan = Artisan::spy();
        try {
            $updater->undo();
            $this->fail('Undo went on.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('state.json', $e->getMessage());
        }
        $artisan->shouldNotHaveReceived('call');

        // With room again, the same Undo works.
        File::deleteDirectory($this->dir.'/work/state.json.tmp');
        $updater->useMaintenanceMode = false;
        $this->assertSame('undone', $updater->undo()['status']);
        $this->assertSame('<?php // old index', File::get($this->dir.'/site/public/index.php'));
    }

    public function test_an_undo_copy_only_partly_deleted_is_not_offered(): void
    {
        $this->seedSite();
        $updater = $this->updater();
        $updater->recordBackup($this->admin->id);
        $updater->prepare($this->makeZip([]), '9.9.9', $this->admin->id);
        $this->assertSame('done', $this->runToEnd($updater)['status']);
        $this->assertTrue($updater->canUndo());

        // The next update starts, and the host stops it while the old copy is being deleted.
        $zip = $this->makeZip([]);
        File::partialMock()->shouldReceive('deleteDirectory')->andThrow(new RuntimeException('stopped'));
        try {
            $updater->prepare($zip, '9.9.9', $this->admin->id);
            $this->fail('The update went on.');
        } catch (RuntimeException $e) {
            $this->assertSame('stopped', $e->getMessage());
        } finally {
            File::swap(new Filesystem);
        }
        $this->assertSame('done', $updater->state()['status']);
        $this->assertFalse($updater->canUndo());
    }

    public function test_the_system_page_opens_when_the_undo_secret_cannot_be_saved(): void
    {
        $updater = $this->updater();
        File::ensureDirectoryExists($this->dir.'/work/rollback');
        File::put($this->dir.'/work/rollback/moved.json', '[]');
        File::put($this->dir.'/work/state.json', '{"status":"done"}');
        // A folder where the new state has to be written, as a full disk would refuse it.
        File::ensureDirectoryExists($this->dir.'/work/state.json.tmp');
        $this->app->instance(Updater::class, $updater);
        $this->actingAs($this->admin)->get(route('admin.system.index'))->assertOk()->assertSee(route('admin.system.update.undo'), false);
    }

    /**
     * Undo puts the old version's files back and then keeps working in the same request. A class
     * of ours that PHP first loads after that point is the old version's, which may lack what the
     * new code calls: so every one the updater uses is loaded before any file moves.
     */
    public function test_the_updater_loads_every_class_of_ours_before_moving_files(): void
    {
        $code = File::get(app_path('Support/Update/Updater.php'));
        preg_match('/function preload\(\): void\s*\{(.*?)\n    \}/s', $code, $preload);
        preg_match_all('/^use App\\\\(?:[A-Za-z]+\\\\)*([A-Za-z]+);$/m', $code, $ours);

        $this->assertNotEmpty($ours[1]);
        foreach ($ours[1] as $class) {
            $this->assertStringContainsString($class.'::class', $preload[1] ?? '', $class.' is used by the updater but not preloaded');
        }
    }

    public function test_host_blocks_in_htaccess_survive_an_update(): void
    {
        $old = "# php -- BEGIN cPanel-generated handler, do not edit\nAddHandler application/x-httpd-ea-php83 .php\n# php -- END cPanel-generated handler, do not edit\n\nRewriteEngine On\nOldRule\n";
        $new = "RewriteEngine On\nNewRule\n";

        $merged = Updater::mergeHtaccess($old, $new);
        $this->assertStringContainsString('ea-php83', $merged);
        $this->assertStringContainsString('NewRule', $merged);
        $this->assertStringNotContainsString('OldRule', $merged);
        $this->assertSame($merged, Updater::mergeHtaccess($merged, $merged), 'A block already there is not added twice.');
        $this->assertSame($new, Updater::mergeHtaccess("OldRule\n", $new));
    }

    public function test_host_blocks_an_older_updater_dropped_are_put_back(): void
    {
        $this->seedSite();
        $original = "# php -- BEGIN cPanel-generated handler, do not edit\nAddHandler application/x-httpd-ea-php83 .php\n# php -- END cPanel-generated handler, do not edit\n\nOldRule\n";
        $live = $this->dir.'/site/.htaccess';
        File::put($live, $original);
        $updater = $this->updater();
        $updater->recordBackup($this->admin->id);
        $updater->prepare($this->makeZip(['.htaccess' => "NewRule\n"]), '9.9.9', $this->admin->id);
        for ($i = 0; $i < 50 && $updater->state()['status'] !== 'swapped'; $i++) {
            $updater->step();
        }

        // 1.1.4 and 1.1.5 swapped the files like this; the last step then runs the new version's code.
        File::put($live, "NewRule\n");
        $this->assertSame('done', $updater->step()['status']);
        $this->assertSame(1, substr_count(File::get($live), 'ea-php83'));
        $this->assertStringContainsString('NewRule', File::get($live));
        $this->assertStringNotContainsString('OldRule', File::get($live));

        $updater->undo();
        $this->assertSame($original, File::get($live));
    }
}

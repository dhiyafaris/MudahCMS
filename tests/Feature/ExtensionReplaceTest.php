<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AddonManager;
use App\Support\Cms;
use App\Support\ExtensionReplacer;
use App\Support\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class ExtensionReplaceTest extends TestCase
{
    use RefreshDatabase;

    private const ADDON = 'replace-test-addon';

    private const THEME = 'replace-test-theme';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Cms::flushMemoryCache();
        AddonManager::flushCache();
        $this->seed();
        $this->admin = User::where('role', User::ROLE_SUPER_ADMIN)->firstOrFail();
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        parent::tearDown();
    }

    private function cleanUp(): void
    {
        foreach ([
            AddonManager::addonsPath().'/'.self::ADDON,
            ThemeManager::themesPath().'/'.self::THEME,
            public_path('theme-assets/'.self::THEME),
            storage_path('app/private/extension-backups/addon/'.self::ADDON),
            storage_path('app/private/extension-backups/theme/'.self::THEME),
        ] as $path) {
            File::deleteDirectory($path);
            File::delete($path.'.json');
        }
        File::delete(glob(storage_path('app/private/replace-test-*.zip')) ?: []);
    }

    private function addonZip(string $version, string $text): UploadedFile
    {
        $path = storage_path("app/private/replace-test-addon-{$version}.zip");
        File::ensureDirectoryExists(dirname($path));
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('addon.json', json_encode(['name' => 'Replace Test', 'slug' => self::ADDON, 'version' => $version, 'slots' => ['body_start']]));
        $zip->addFromString('template.html', "<div>{$text}</div>");
        $zip->addFromString('style.css', '.x { color: red; }');
        $zip->close();

        return new UploadedFile($path, 'addon.zip', 'application/zip', null, true);
    }

    private function themeZip(string $version, array $assets): UploadedFile
    {
        $path = storage_path("app/private/replace-test-theme-{$version}.zip");
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('theme.json', json_encode(['name' => 'Replace Theme', 'slug' => self::THEME, 'version' => $version]));
        $zip->addFromString('templates/layout.html', '<html><body>{{{ slot.content }}}</body></html>');
        foreach (['home', 'posts-index', 'post-show', 'page-show'] as $t) {
            $zip->addFromString("templates/{$t}.html", "<h1>{$version}</h1>");
        }
        foreach ($assets as $name) {
            $zip->addFromString("assets/{$name}", '.a{}');
        }
        $zip->close();

        return new UploadedFile($path, 'theme.zip', 'application/zip', null, true);
    }

    private function liveTemplate(): string
    {
        return File::get(AddonManager::addonsPath().'/'.self::ADDON.'/template.html');
    }

    public function test_a_new_version_waits_for_confirmation_keeps_the_old_one_and_can_be_put_back(): void
    {
        // First upload of a new add-on installs straight away, as before.
        $this->actingAs($this->admin)->post('/admin/addons/upload', ['addon_zip' => $this->addonZip('1.0.0', 'old')])->assertRedirect('/admin/addons');
        $this->assertStringContainsString('old', $this->liveTemplate());

        // Uploading it again changes nothing until confirmed.
        $this->post('/admin/addons/upload', ['addon_zip' => $this->addonZip('1.1.0', 'new')])->assertRedirect('/admin/addons');
        $this->assertStringContainsString('old', $this->liveTemplate());
        $this->get('/admin/addons')->assertOk()
            ->assertSee(__('cms.studio.replace_heading', ['name' => 'Replace Test']))
            ->assertSee('v1.0.0')->assertSee('v1.1.0')
            ->assertSee(__('cms.studio.replace_newer'));

        $this->post('/admin/extensions/addon/replace')->assertRedirect('/admin/addons')->assertSessionHasNoErrors();
        $this->assertStringContainsString('new', $this->liveTemplate());
        $this->assertSame('1.0.0', ExtensionReplacer::backup('addon', self::ADDON)['version']);
        $this->assertNull(ExtensionReplacer::pending('addon'));
        $this->get('/admin/addons')->assertSee(__('cms.studio.restore_version', ['version' => '1.0.0']))
            ->assertDontSee(__('cms.studio.replace_newer'));

        // Restore puts the old version back; there is then nothing left to restore.
        $this->post('/admin/extensions/addon/'.self::ADDON.'/restore')->assertRedirect('/admin/addons')->assertSessionHasNoErrors();
        $this->assertStringContainsString('old', $this->liveTemplate());
        $this->assertNull(ExtensionReplacer::backup('addon', self::ADDON));
        $this->post('/admin/extensions/addon/'.self::ADDON.'/restore')->assertSessionHasErrors('restore');
        $this->assertStringContainsString('old', $this->liveTemplate());
    }

    public function test_an_older_upload_is_flagged_and_cancelling_changes_nothing(): void
    {
        $this->actingAs($this->admin)->post('/admin/addons/upload', ['addon_zip' => $this->addonZip('2.0.0', 'current')]);
        $this->post('/admin/addons/upload', ['addon_zip' => $this->addonZip('1.0.0', 'ancient')]);

        $this->get('/admin/addons')->assertSee(__('cms.studio.replace_older'));
        $staging = ExtensionReplacer::pending('addon')['staging'];
        $this->assertDirectoryExists($staging);

        $this->post('/admin/extensions/addon/replace/cancel')->assertRedirect('/admin/addons');
        $this->assertDirectoryDoesNotExist($staging);
        $this->assertNull(ExtensionReplacer::pending('addon'));
        $this->assertStringContainsString('current', $this->liveTemplate());
        $this->assertNull(ExtensionReplacer::backup('addon', self::ADDON));

        // Confirming when nothing is waiting is refused politely.
        $this->post('/admin/extensions/addon/replace')->assertSessionHasErrors('replace');
    }

    public function test_a_theme_can_be_replaced_and_restored_with_its_public_files(): void
    {
        $this->actingAs($this->admin)->post('/admin/themes/upload', ['theme_zip' => $this->themeZip('1.0.0', ['old.css'])])->assertSessionHasNoErrors();
        $this->post('/admin/themes/upload', ['theme_zip' => $this->themeZip('1.0.0', ['new.css'])])->assertSessionHasNoErrors();
        $this->get('/admin/themes')->assertSee(__('cms.studio.replace_same'));

        $this->post('/admin/extensions/theme/replace')->assertRedirect('/admin/themes');
        $this->assertFileExists(public_path('theme-assets/'.self::THEME.'/new.css'));
        $this->assertFileDoesNotExist(public_path('theme-assets/'.self::THEME.'/old.css'));

        $this->post('/admin/extensions/theme/'.self::THEME.'/restore')->assertRedirect('/admin/themes');
        $this->assertFileExists(public_path('theme-assets/'.self::THEME.'/old.css'));
        $this->assertFileDoesNotExist(public_path('theme-assets/'.self::THEME.'/new.css'), 'The other version\'s public files are cleared.');
    }

    public function test_deleting_forgets_the_kept_version_and_editors_cannot_replace_or_restore(): void
    {
        $this->actingAs($this->admin)->post('/admin/addons/upload', ['addon_zip' => $this->addonZip('1.0.0', 'one')]);
        $this->post('/admin/addons/upload', ['addon_zip' => $this->addonZip('1.0.1', 'two')]);
        $this->post('/admin/extensions/addon/replace');

        $editor = User::where('role', User::ROLE_EDITOR)->firstOrFail();
        $this->actingAs($editor)->post('/admin/extensions/addon/'.self::ADDON.'/restore')->assertForbidden();
        $this->actingAs($editor)->post('/admin/extensions/addon/replace')->assertForbidden();
        $this->actingAs($editor)->get('/admin/addons')->assertOk()->assertDontSee(__('cms.studio.restore_version', ['version' => '1.0.0']));

        $this->actingAs($this->admin)->delete('/admin/addons/'.self::ADDON)->assertRedirect();
        $this->assertNull(ExtensionReplacer::backup('addon', self::ADDON), 'A deleted add-on never comes back from its old copy.');
    }
}

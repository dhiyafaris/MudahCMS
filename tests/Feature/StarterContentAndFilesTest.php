<?php

namespace Tests\Feature;

use App\Models\BioLink;
use App\Models\GalleryItem;
use App\Models\Page;
use App\Models\Revision;
use App\Models\User;
use App\Support\AddonManager;
use App\Support\Cms;
use App\Support\ExtensionReplacer;
use App\Support\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StarterContentAndFilesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        BioLink::query()->delete();
        GalleryItem::query()->delete();
        Cms::setSetting('module_gallery', '0', 'modules');
        Cms::flushMemoryCache();
        $this->actingAs(User::where('email', 'admin@example.com')->firstOrFail());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(ThemeManager::themesPath().'/lock-test');
        File::deleteDirectory(public_path('theme-assets/lock-test'));
        File::deleteDirectory(AddonManager::addonsPath().'/lock-addon');
        parent::tearDown();
    }

    private function save(Page $page, array $with): void
    {
        $this->putJson(route('admin.builder.save', $page), $with + [
            'title' => $page->title, 'slug' => $page->slug, 'status' => $page->status, 'sections' => $page->sections(),
        ])->assertOk();
        Cms::flushMemoryCache();
    }

    public function test_a_new_starter_page_is_a_draft_and_adds_samples_only_once_live(): void
    {
        $this->post(route('admin.builder.create-page'), ['title' => 'Our Work', 'blueprint' => 'gallery'])
            ->assertRedirect(route('admin.builder.edit', ['page' => $page = Page::latest('id')->first(), 'starter' => 'gallery']));
        $this->assertSame(Page::STATUS_DRAFT, $page->status);
        $this->get(route('admin.builder.edit', ['page' => $page, 'starter' => 'gallery']))->assertOk()->assertSee('"starter":"gallery"', false);
        $this->assertSame(0, GalleryItem::count());
        $this->assertFalse(Cms::moduleEnabled('gallery'));

        $this->save($page, ['blueprint' => 'gallery']);
        $this->assertSame(0, GalleryItem::count());
        $this->save($page->refresh(), ['blueprint' => 'gallery', 'status' => Page::STATUS_PUBLISHED]);
        $this->assertGreaterThan(0, GalleryItem::count());
        $this->assertTrue(Cms::moduleEnabled('gallery'));
    }

    public function test_loading_a_blueprint_changes_nothing_and_an_undone_one_adds_nothing(): void
    {
        $page = Page::create(['title' => 'Plain', 'slug' => 'plain', 'status' => 'published', 'sections_json' => json_encode([['id' => 'a', 'type' => 'heading', 'data' => ['title' => 'Hi']]])]);
        $this->postJson(route('admin.builder.blueprint', $page), ['blueprint' => 'gallery'])
            ->assertOk()->assertJsonPath('message', __('cms.builder.blueprint_loaded_samples'));
        $this->save($page, ['blueprint' => 'gallery']);
        $this->assertSame(0, GalleryItem::count());
        $this->assertFalse(Cms::moduleEnabled('gallery'));

        foreach (['../x', 'nope', '<b>'] as $odd) {
            $this->save($page, ['blueprint' => $odd]);
            $this->get(route('admin.builder.edit', ['page' => $page, 'starter' => $odd]))->assertOk()->assertSee('"starter":""', false);
        }
    }

    public function test_only_one_change_at_a_time_per_theme(): void
    {
        $held = ExtensionReplacer::lock('theme', 'lock-test');
        $other = ExtensionReplacer::lock('theme', 'another-one', 0);
        try {
            ExtensionReplacer::lock('theme', 'lock-test', 0);
            $this->fail('A second change got in.');
        } catch (ValidationException $e) {
            $this->assertSame(__('cms.studio.busy'), $e->getMessage());
        }
        fclose($held);
        $this->assertIsResource(ExtensionReplacer::lock('theme', 'lock-test', 0));
        $this->assertIsResource($other);
    }

    public function test_a_file_that_cannot_be_written_leaves_the_old_one(): void
    {
        $this->assertTrue(ThemeManager::duplicate('starter', 'lock-test', 'Lock Test')['ok']);
        $file = ThemeManager::themesPath().'/lock-test/templates/home.html';
        $old = (string) file_get_contents($file);
        // The new copy has nowhere to go: a file sits where the storage folder should be.
        $storage = storage_path();
        $blocked = storage_path('framework/testing/blocked-storage');
        File::put($blocked, '');

        $url = route('admin.themes.editor', ['slug' => 'lock-test', 'file' => 'templates/home.html']);
        $save = fn () => $this->from($url)->put(route('admin.themes.editor.save', 'lock-test'), ['file' => 'templates/home.html', 'content' => '<p>New</p>']);
        $this->app->useStoragePath($blocked);
        try {
            $save()->assertSessionHasErrors('file');
            ExtensionReplacer::putFile($file, '<p>New</p>');
            $this->fail('The file was saved.');
        } catch (ValidationException) {
            $this->assertSame($old, file_get_contents($file));
        } finally {
            $this->app->useStoragePath($storage);
            File::delete($blocked);
        }

        $save()->assertSessionHasNoErrors();
        $this->assertSame('<p>New</p>', file_get_contents($file));
        $this->assertSame([], glob(storage_path('app/private/staging-files-*')));
    }

    public function test_an_add_on_edit_keeps_the_version_it_replaces(): void
    {
        $this->assertTrue(AddonManager::scaffold('lock-addon', 'Lock Addon')['ok']);
        $old = (string) file_get_contents(AddonManager::addonsPath().'/lock-addon/style.css');
        $this->put(route('admin.addons.editor.save', 'lock-addon'), ['file' => 'style.css', 'content' => '.x { color: red; }'])->assertSessionHasNoErrors();

        $revision = Revision::where('resource_key', 'lock-addon:style.css')->latest('id')->firstOrFail();
        $this->post(route('admin.revisions.restore', $revision))->assertSessionHasNoErrors();
        $this->assertSame(trim($old), trim((string) file_get_contents(AddonManager::addonsPath().'/lock-addon/style.css')));
    }

    public function test_lists_in_web_addresses_are_ignored(): void
    {
        Cms::setSetting('module_blog', '1', 'modules');
        Cms::flushMemoryCache();
        foreach (['home', 'news.index'] as $route) {
            foreach (['q', 'category', 'page', 'preview_theme'] as $name) {
                $this->get(route($route).'?'.$name.'[]=x&'.$name.'[a][b]=y')->assertOk();
            }
        }
        foreach (['posts', 'pages', 'products', 'gallery', 'orders', 'media', 'revisions', 'submissions'] as $list) {
            $this->get(route('admin.'.$list.'.index').'?q[]=x&category[]=x&status[]=x&type[]=x&addon[]=x&page[]=2')->assertOk();
        }
        auth()->logout();
        $this->get(route('news.index').'?q[]=x')->assertOk();
    }
}

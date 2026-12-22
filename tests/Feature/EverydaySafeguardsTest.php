<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Revision;
use App\Models\SecurityLog;
use App\Models\Setting;
use App\Models\User;
use App\Support\AddonManager;
use App\Support\Cms;
use App\Support\ExtensionReplacer;
use App\Support\PageBuilder\SectionRenderer;
use App\Support\Update\Updater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class EverydaySafeguardsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(AddonManager::addonsPath().'/copy-test');
        File::deleteDirectory(storage_path('framework/testing/copy-over'));
        Cms::flushMemoryCache();
        parent::tearDown();
    }

    public function test_failed_logins_never_push_out_other_security_entries(): void
    {
        SecurityLog::record('user_deleted', 'warning');
        for ($i = 0; $i < SecurityLog::MAX_RECORDS + 20; $i++) {
            SecurityLog::record('login_failed', 'warning');
        }

        $this->assertSame(1, SecurityLog::where('event', 'user_deleted')->count());
        $this->assertSame(SecurityLog::MAX_GUEST_RECORDS, SecurityLog::where('event', 'login_failed')->count());

        for ($i = 0; $i < SecurityLog::MAX_RECORDS; $i++) {
            SecurityLog::record('logout');
        }
        $this->assertSame(SecurityLog::MAX_RECORDS, SecurityLog::whereNotIn('event', SecurityLog::GUEST_EVENTS)->count());
        $this->assertSame(SecurityLog::MAX_GUEST_RECORDS, SecurityLog::where('event', 'login_failed')->count());
    }

    public function test_the_second_of_two_editors_is_warned_before_replacing_the_first(): void
    {
        $page = Page::create(['title' => 'About', 'slug' => 'about-x', 'body' => '<p>A</p>', 'status' => 'published'])->fresh();
        $post = Post::create(['title' => 'News', 'slug' => 'news-x', 'body' => '<p>A</p>', 'status' => 'published', 'published_at' => now()])->fresh();

        foreach ([['pages', $page, 'admin.pages'], ['posts', $post, 'admin.posts']] as [$table, $item, $route]) {
            $form = ['title' => 'Mine', 'slug' => $item->slug, 'body' => '<p>Mine</p>', 'status' => 'published', 'edit_version' => $item->editVersion()];
            $this->actingAs($this->admin)->get(route($route.'.edit', $item))->assertSee($item->editVersion());
            DB::table($table)->where('id', $item->id)->update(['title' => 'Theirs']);

            $this->from(route($route.'.edit', $item))->put(route($route.'.update', $item), $form)->assertRedirect();
            $this->assertSame('Theirs', $item->fresh()->title);

            // The form is shown again with the typed text and the new version: saving again works.
            $this->get(route($route.'.edit', $item))->assertSee(__('cms.common.edit_clash'))->assertSee('value="Mine"', false)->assertSee($item->fresh()->editVersion());
            $this->put(route($route.'.update', $item), ['edit_version' => $item->fresh()->editVersion()] + $form)->assertSessionHasNoErrors();
            $this->assertSame('Mine', $item->fresh()->title);
            $this->assertStringContainsString('Theirs', (string) json_encode(Revision::latest('id')->first()->getAttributes()));
        }
    }

    public function test_a_mistake_in_the_first_save_does_not_skip_the_edit_warning(): void
    {
        $page = Page::create(['title' => 'About', 'slug' => 'about-y', 'body' => '<p>A</p>', 'status' => 'published'])->fresh();
        $post = Post::create(['title' => 'News', 'slug' => 'news-y', 'body' => '<p>A</p>', 'status' => 'published', 'published_at' => now()])->fresh();

        foreach ([['pages', $page, 'admin.pages'], ['posts', $post, 'admin.posts']] as [$table, $item, $route]) {
            $opened = $item->editVersion();
            $form = ['title' => 'Mine', 'slug' => $item->slug, 'body' => '<p>Mine</p>', 'status' => 'published', 'edit_version' => $opened];
            DB::table($table)->where('id', $item->id)->update(['title' => 'Theirs']);

            $this->actingAs($this->admin)->from(route($route.'.edit', $item))
                ->put(route($route.'.update', $item), ['title' => ''] + $form)->assertRedirect();
            $this->get(route($route.'.edit', $item))->assertSee('name="edit_version" value="'.$opened.'"', false);
            $this->put(route($route.'.update', $item), $form)->assertSessionHasErrors('edit_version');
            $this->assertSame('Theirs', $item->fresh()->title);
        }
    }

    public function test_boxes_unticked_before_a_failed_save_stay_unticked(): void
    {
        $page = Page::create(['title' => 'About', 'slug' => 'about-z', 'body' => '', 'status' => 'published', 'show_in_nav' => true])->fresh();
        $ticked = fn (string $url, string $name): bool => preg_match('/name="'.$name.'" value="1"\s+checked/', (string) $this->get($url)->assertOk()->getContent()) === 1;
        $edit = route('admin.pages.edit', $page);
        $this->actingAs($this->admin);
        $this->assertTrue($ticked($edit, 'show_in_nav'));

        $form = ['title' => '', 'slug' => 'about-z', 'body' => '', 'status' => 'published'];
        $this->from($edit)->put(route('admin.pages.update', $page), $form)->assertSessionHasErrors('title');
        $this->assertFalse($ticked($edit, 'show_in_nav'));
        $this->from($edit)->put(route('admin.pages.update', $page), $form + ['show_in_nav' => '1'])->assertSessionHasErrors('title');
        $this->assertTrue($ticked($edit, 'show_in_nav'));

        // Site Settings: only the boxes of a group that was sent count as unticked.
        $settings = route('admin.settings.edit');
        $this->assertTrue($ticked($settings, 'module_blog'));
        $this->from($settings)->put(route('admin.settings.update'), ['site_title' => '', 'modules_settings_present' => '1', 'module_shop' => '1'])->assertSessionHasErrors('site_title');
        $html = (string) $this->get($settings)->getContent();
        $this->assertMatchesRegularExpression('/name="module_shop" value="1"\s+checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="module_blog" value="1"\s+checked/', $html);
        $this->assertMatchesRegularExpression('/name="shop_enable_whatsapp" value="1"\s+checked/', $html);
    }

    public function test_the_page_builder_warns_and_keeps_working_after_its_own_saves(): void
    {
        $page = Page::create(['title' => 'Built', 'slug' => 'built-x', 'body' => '', 'status' => 'published'])->fresh();
        $save = fn (string $title, string $version) => $this->actingAs($this->admin)->putJson(route('admin.builder.save', $page), [
            'title' => $title, 'slug' => 'built-x', 'status' => 'published', 'edit_version' => $version,
            'sections' => [['id' => 'h1', 'type' => 'heading', 'data' => ['title' => $title]]],
        ]);

        $opened = $page->editVersion();
        $first = $save('One', $opened)->assertOk()->json('edit_version');
        $second = $save('Two', $first)->assertOk()->json('edit_version');
        $this->assertSame($page->fresh()->editVersion(), $second);

        $clash = $save('Other person', $opened)->assertStatus(409)->json('edit_version');
        $this->assertSame('Two', $page->fresh()->title);
        $save('Other person', $clash)->assertOk();
    }

    public function test_settings_are_saved_all_together_or_not_at_all(): void
    {
        Cms::setSetting('site_title', 'Before', 'general');
        $saves = 0;
        Setting::saving(function () use (&$saves) {
            if (++$saves === 4) {
                throw new RuntimeException('stopped half-way');
            }
        });

        $this->actingAs($this->admin)->put(route('admin.settings.update'), [
            'site_title' => 'After', 'site_tagline' => 'New', 'contact_email' => 'new@example.com', 'contact_phone' => '1', 'site_locale' => 'en', 'active_theme' => 'starter',
            'social_links_present' => '1', 'social_links' => [['label' => 'New', 'url' => 'https://example.com/new']],
        ])->assertStatus(500);

        Cms::flushMemoryCache();
        $this->assertSame(4, $saves);
        $this->assertSame('Before', Cms::setting('site_title'));
        $this->assertStringNotContainsString('example.com', (string) Cms::setting('social_links'));
    }

    public function test_an_install_that_cannot_write_every_file_changes_nothing(): void
    {
        $base = storage_path('framework/testing/copy-over');
        foreach (['from' => ['a.txt' => 'new a', 'sub/b.txt' => 'new b'], 'to' => ['a.txt' => 'old a', 'keep.txt' => 'keep']] as $dir => $files) {
            foreach ($files as $name => $text) {
                File::ensureDirectoryExists(dirname("{$base}/{$dir}/{$name}"));
                File::put("{$base}/{$dir}/{$name}", $text);
            }
        }
        $names = fn ($dir) => collect(File::allFiles($dir))->map(fn ($f) => $f->getRelativePathname())->sort()->values()->all();

        // The disk fills up on the second file.
        $copies = 0;
        File::partialMock()->shouldReceive('copy')->andReturnUsing(function ($from, $to) use (&$copies) {
            return file_put_contents($to, ++$copies === 2 ? '' : file_get_contents($from)) !== false;
        });
        $this->assertFalse(ExtensionReplacer::copyOver("{$base}/from", "{$base}/to"));
        $this->assertSame('old a', file_get_contents("{$base}/to/a.txt"));
        $this->assertSame(['a.txt', 'keep.txt'], $names("{$base}/to"));

        $copies = 0;
        $res = AddonManager::applyBundle('copy-test', [
            'addon.json' => json_encode(['name' => 'Copy test', 'slug' => 'copy-test', 'version' => '1.0.0', 'slots' => ['shortcode']]),
            'template.html' => '<p>Hi</p>',
        ]);
        $this->assertSame([__('cms.studio.install_failed')], $res['errors']);
        $this->assertDirectoryDoesNotExist(AddonManager::addonsPath().'/copy-test');

        $copies = 10;
        $this->assertTrue(ExtensionReplacer::copyOver("{$base}/from", "{$base}/to"));
        $this->assertSame('new a', file_get_contents("{$base}/to/a.txt"));
        $this->assertSame('keep', file_get_contents("{$base}/to/keep.txt"));
    }

    public function test_long_shops_come_in_parts_and_short_ones_stay_the_same(): void
    {
        Cms::setSetting('module_shop', '1', 'modules');
        Product::query()->delete();
        $add = function (int $count, string $category) {
            for ($i = 0; $i < $count; $i++) {
                Product::create(['name' => "{$category} {$i}", 'slug' => strtolower("{$category}-{$i}"), 'category' => $category, 'price_sen' => 100, 'stock_status' => 'in_stock', 'is_active' => true]);
            }
        };
        Page::create(['title' => 'Shop', 'slug' => 'shop-x', 'body' => '', 'status' => 'published', 'sections_json' => json_encode([['id' => 'p1', 'type' => 'products', 'data' => []]])]);
        $cards = fn (string $query) => substr_count((string) $this->get('/shop-x'.$query)->assertOk()->getContent(), '<article class="mc-product-card"');

        $add(SectionRenderer::LIST_PART - 5, 'Tea');
        $add(5, 'Coffee');
        $this->assertSame(SectionRenderer::LIST_PART, $cards(''));
        $this->get('/shop-x')->assertSee('data-mc-shop-filters', false)->assertDontSee('mc-load-more', false);

        $add(3, 'Cake');
        $this->assertSame(SectionRenderer::LIST_PART, $cards(''));
        $this->get('/shop-x')->assertSee('mc-load-more', false)->assertDontSee('data-mc-shop-filters', false);
        $this->assertSame(3, $cards('?shop_page=2'));
        $this->assertSame(3, $cards('?shop_page=99999999999999999999'));
        $this->assertSame(5, $cards('?shop_category=Coffee'));
        foreach (['?shop_category[]=x&shop_page[]=2', '?shop_category=%22%3E%3Cscript%3E', '?shop_page=-4'] as $odd) {
            $this->assertSame(SectionRenderer::LIST_PART, $cards($odd));
        }
    }

    public function test_expired_cache_entries_are_cleared_once_a_day(): void
    {
        config(['cache.default' => 'database']);
        DB::table('cache')->insert([
            ['key' => 'old', 'value' => 'i:1;', 'expiration' => now()->subHour()->getTimestamp()],
            ['key' => 'current', 'value' => 'i:1;', 'expiration' => now()->addHour()->getTimestamp()],
        ]);

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();

        $this->assertSame(0, DB::table('cache')->where('key', 'old')->count());
        $this->assertSame(1, DB::table('cache')->where('key', 'current')->count());
    }

    public function test_an_open_page_can_get_a_fresh_form_token(): void
    {
        $token = $this->get(route('cms.session.token'))->assertOk()->json('token');
        $this->assertSame(session()->token(), $token);
        $this->assertStringContainsString('no-store', (string) $this->get(route('cms.session.token'))->headers->get('Cache-Control'));
    }

    public function test_undo_keeps_the_owner_signed_in_when_the_old_database_does_not_know_the_session(): void
    {
        config(['session.driver' => 'database']);
        $id = str_repeat('a', 40);
        DB::table('sessions')->insert(['id' => $id, 'payload' => base64_encode(serialize([])), 'last_activity' => time()]);
        $this->mock(Updater::class, fn ($mock) => $mock->shouldReceive('undo')->once()->andReturnUsing(function () {
            DB::table('sessions')->delete();

            return ['status' => 'undone', 'to' => '1.1.6'];
        }));

        $this->actingAs($this->admin)->withCookie(config('session.cookie'), $id)
            ->post(route('admin.system.update.undo'), ['current_password' => 'password'])->assertRedirect();

        $this->assertStringContainsString(__('cms.update.undone', ['version' => '1.1.6']), base64_decode((string) DB::table('sessions')->value('payload')));
    }
}

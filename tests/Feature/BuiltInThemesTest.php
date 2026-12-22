<?php

namespace Tests\Feature;

use App\Models\GalleryItem;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Revision;
use App\Models\User;
use App\Support\Cms;
use App\Support\ExtensionReplacer;
use App\Support\ExtensionSecurityScanner;
use App\Support\PageBuilder\SectionCatalog;
use App\Support\ThemeManager;
use App\Support\ThemeTemplateCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class BuiltInThemesTest extends TestCase
{
    use RefreshDatabase;

    /** Built-in themes besides the starter fallback, which other tests already cover. */
    private const BUILT_IN = ['editorial', 'storefront', 'showcase'];

    /** @var list<string> */
    private array $cleanupDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanupDirs as $dir) {
            File::deleteDirectory($dir);
        }
        parent::tearDown();
    }

    private function fileHashes(string $slug): array
    {
        $hashes = [];
        foreach (File::allFiles(base_path('themes/'.$slug)) as $file) {
            $hashes[$file->getRelativePathname()] = md5_file($file->getPathname());
        }

        return $hashes;
    }

    public function test_every_built_in_theme_passes_the_scanner_and_has_no_empty_pages(): void
    {
        foreach (self::BUILT_IN as $slug) {
            $scan = ExtensionSecurityScanner::validateThemeDirectory(base_path('themes/'.$slug));
            $this->assertTrue($scan['valid'], $slug.': '.implode(' | ', $scan['errors']));
            $this->assertSame([], ThemeTemplateCheck::forTheme($slug, 'en'), $slug.' has template warnings');
        }
    }

    public function test_every_built_in_theme_ships_its_published_assets(): void
    {
        foreach (self::BUILT_IN as $slug) {
            foreach (['css/style.css', 'js/main.js'] as $file) {
                $this->assertFileEquals(
                    base_path("themes/{$slug}/assets/{$file}"),
                    public_path("theme-assets/{$slug}/{$file}"),
                    "{$slug}: public copy of {$file} is out of date"
                );
            }
        }
    }

    public function test_the_editorial_theme_renders_the_blog_and_an_article(): void
    {
        $this->seed();
        $this->assertTrue(ThemeManager::activate('editorial', false)['ok']);
        $post = Post::query()->whereNotNull('published_at')->firstOrFail();

        $this->get('/news')
            ->assertOk()
            ->assertSee('theme-assets/editorial/css/style.css', false)
            ->assertSee('class="wrap margin-list"', false)
            ->assertSee($post->title);

        $this->get('/news/'.$post->slug)
            ->assertOk()
            ->assertSee('class="story-title"', false)
            ->assertSee($post->title)
            ->assertSee('class="prose"', false);
    }

    public function test_the_storefront_theme_renders_the_shop_frame_the_blog_and_an_article(): void
    {
        $this->seed();
        $this->assertTrue(ThemeManager::activate('storefront', false)['ok']);
        Cms::setSetting('whatsapp', '60123456789', 'contact');
        Cms::flushMemoryCache();
        $post = Post::query()->whereNotNull('published_at')->firstOrFail();

        $this->get('/news')
            ->assertOk()
            ->assertSee('theme-assets/storefront/css/style.css', false)
            ->assertSee('class="card-grid"', false)
            ->assertSee('class="order-btn"', false)
            ->assertSee(__('cms.front.order_whatsapp'))
            ->assertSee($post->title);

        $this->get('/news/'.$post->slug)
            ->assertOk()
            ->assertSee('class="article-title"', false)
            ->assertSee($post->title)
            ->assertSee('class="prose"', false);
    }

    public function test_the_storefront_front_page_shows_the_hero_the_steps_and_the_contact_form(): void
    {
        $this->seed();
        Page::query()->update(['is_home' => false]);
        $this->assertTrue(ThemeManager::activate('storefront', false)['ok']);
        Cms::setSetting('whatsapp', '60123456789', 'contact');
        Cms::setSetting('blog_label', 'Promotions', 'general');
        Cms::flushMemoryCache();

        $this->get('/')
            ->assertOk()
            ->assertSee('class="hero-title"', false)
            ->assertSee('class="steps"', false)
            ->assertSee('order-btn order-btn-lg', false)
            ->assertSee('cms-addon-contact', false)
            ->assertSee(Cms::blogLabel());
    }

    public function test_the_showcase_theme_shows_the_rail_the_wall_and_an_article(): void
    {
        $this->seed();
        Page::query()->update(['is_home' => false]);
        $this->assertTrue(ThemeManager::activate('showcase', false)['ok']);
        $post = Post::query()->whereNotNull('published_at')->firstOrFail();

        $this->get('/')
            ->assertOk()
            ->assertSee('class="has-rail"', false)
            ->assertSee('class="site-rail"', false)
            ->assertSee('class="rail-title"', false)
            ->assertSee('class="intro-title"', false)
            ->assertSee('cms-addon-contact', false);

        $this->get('/news')
            ->assertOk()
            ->assertSee('class="wall"', false)
            ->assertSee($post->title);

        $this->get('/news/'.$post->slug)
            ->assertOk()
            ->assertSee('class="article-title"', false)
            ->assertSee('class="prose"', false);
    }

    public function test_showcase_leaves_out_the_rail_when_a_page_hides_its_header(): void
    {
        $this->seed();
        $this->assertTrue(ThemeManager::activate('showcase', false)['ok']);
        $page = Page::query()->create([
            'title' => 'Links',
            'slug' => 'links',
            'body' => '',
            'sections_json' => json_encode([SectionCatalog::make('heading')]),
            'status' => 'published',
            'hide_header' => true,
        ]);

        $this->get('/'.$page->slug)
            ->assertOk()
            ->assertDontSee('has-rail', false)
            ->assertDontSee('class="site-rail"', false)
            ->assertDontSee('<body class=""', false);
    }

    /** Captions and dates use their own colour, so they stay readable even on a mid-grey wall. */
    public function test_showcase_text_is_readable_in_every_preset(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('themes/showcase/theme.json')), true);
        foreach ($manifest['presets'] as $key => $preset) {
            $t = $preset['tokens'];
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($t['text_color'], $t['bg_color']), "{$key}: text");
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($t['text_color'], $t['tint_color']), "{$key}: text on tint");
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($t['muted_color'], $t['bg_color']), "{$key}: captions");
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($t['muted_color'], $t['tint_color']), "{$key}: captions on tint");
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($t['accent_color'], $t['bg_color']), "{$key}: links");
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($t['accent_color'], $t['on_accent']), "{$key}: buttons");
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($t['accent_dark'], $t['on_accent']), "{$key}: button hover");
        }
    }

    public function test_colour_presets_cover_every_token(): void
    {
        foreach (self::BUILT_IN as $slug) {
            $manifest = json_decode((string) file_get_contents(base_path("themes/{$slug}/theme.json")), true);
            $tokenKeys = array_keys($manifest['tokens']);
            sort($tokenKeys);

            foreach ($manifest['presets'] as $key => $preset) {
                $presetKeys = array_keys($preset['tokens']);
                sort($presetKeys);
                $this->assertSame($tokenKeys, $presetKeys, "{$slug} preset {$key} misses a colour");
            }
        }
    }

    /** Prices and buttons sit on the accent colour, so every Storefront preset keeps them readable. */
    public function test_storefront_price_tags_are_readable_in_every_preset(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('themes/storefront/theme.json')), true);
        foreach ($manifest['presets'] as $key => $preset) {
            $t = $preset['tokens'];
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($t['accent_color'], $t['on_accent']), "{$key}: tag text");
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($t['text_color'], $t['bg_color']), "{$key}: body text");
        }
    }

    /** Buttons, badges and highlighted links sit on the margin colour in Page Builder sections. */
    public function test_editorial_buttons_are_readable_in_every_preset(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('themes/editorial/theme.json')), true);
        foreach ($manifest['presets'] as $key => $preset) {
            $t = $preset['tokens'];
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($t['accent_color'], $t['on_accent']), "{$key}: text on the margin colour");
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($t['text_color'], $t['bg_color']), "{$key}: body text");
        }
    }

    public function test_fonts_chosen_under_another_theme_do_not_replace_a_themes_own_fonts(): void
    {
        $this->seed();
        // Chosen while Starter was the active theme.
        ThemeManager::saveTypographyAndLayout(['heading_font' => 'Inter', 'body_font' => 'Inter']);
        $this->get('/')->assertOk()->assertSee('fonts.googleapis.com', false);

        $this->assertTrue(ThemeManager::activate('editorial', false)['ok']);
        Cms::flushMemoryCache();
        $this->get('/news')->assertOk()->assertDontSee('fonts.googleapis.com', false);
        $this->assertSame('default', ThemeManager::getTypographyAndLayout()['heading_font']);

        // Chosen while Editorial is active: then they apply.
        ThemeManager::saveTypographyAndLayout(['heading_font' => 'Inter', 'body_font' => 'default']);
        Cms::flushMemoryCache();
        $this->get('/news')->assertOk()->assertSee('fonts.googleapis.com', false);
    }

    public function test_saving_colours_under_a_theme_with_its_own_fonts_keeps_the_fonts_of_the_other_theme(): void
    {
        $this->seed();
        ThemeManager::saveTypographyAndLayout(['heading_font' => 'Inter', 'body_font_custom' => 'Lexend']);
        $this->assertTrue(ThemeManager::activate('editorial', false)['ok']);
        Cms::flushMemoryCache();

        // The form as the Design page shows it, with nothing changed about the fonts.
        ThemeManager::saveTypographyAndLayout(ThemeManager::getTypographyAndLayout());
        $this->assertTrue(ThemeManager::activate('starter', false)['ok']);
        Cms::flushMemoryCache();
        $this->assertSame('Inter', ThemeManager::getTypographyAndLayout()['heading_font']);
        $this->assertSame('Lexend', ThemeManager::getTypographyAndLayout()['body_font_custom']);
    }

    public function test_width_and_header_choices_reach_the_themes_and_the_rest_is_explained(): void
    {
        $this->seed();
        foreach (['editorial', 'storefront'] as $slug) {
            $this->assertStringNotContainsString('--theme-content-width', ThemeManager::renderTokenStyles($slug));
            $css = File::get(base_path("themes/{$slug}/assets/css/style.css"));
            foreach (['--theme-content-width', '--theme-header-direction', '--theme-text-align'] as $var) {
                $this->assertStringContainsString("var({$var}", $css, "{$slug} ignores {$var}");
            }
        }
        ThemeManager::saveTypographyAndLayout(['container_width' => '1320px', 'header_style' => 'centered']);
        Cms::flushMemoryCache();
        $styles = ThemeManager::renderTokenStyles('editorial');
        $this->assertStringContainsString('--theme-content-width: 1320px', $styles);
        $this->assertStringContainsString('--theme-header-direction: column', $styles);

        // Showcase has a side rail and photos from edge to edge.
        $this->assertTrue(ThemeManager::activate('showcase', false)['ok']);
        Cms::flushMemoryCache();
        $this->actingAs(User::where('role', 'super_admin')->firstOrFail())->get(route('admin.design.customize'))->assertOk()
            ->assertDontSee('id="header_style"', false)
            ->assertSee('<input type="hidden" name="header_style" value="centered">', false)
            ->assertSee(__('cms.design.width_builder_only'));
    }

    public function test_a_theme_folder_with_capitals_keeps_its_colours(): void
    {
        $this->seed();
        $dir = base_path('themes/ClientTheme');
        try {
            File::copyDirectory(base_path('themes/starter'), $dir);
            $this->assertSame('ClientTheme', ThemeManager::find('ClientTheme')['slug'] ?? null);
            $this->assertStringContainsString('--theme-accent:', ThemeManager::renderTokenStyles('ClientTheme'));
            $this->assertNull(ThemeManager::find('../themes/ClientTheme'));
        } finally {
            File::deleteDirectory($dir);
            File::deleteDirectory(public_path('theme-assets/ClientTheme'));
        }
    }

    public function test_an_upload_with_a_space_in_its_name_is_found(): void
    {
        $file = public_path('uploads/test my photo.jpg');
        File::ensureDirectoryExists(dirname($file));
        File::put($file, 'x');
        try {
            $this->assertFalse(Cms::uploadIsMissing('/uploads/test%20my%20photo.jpg'));
            $this->assertFalse(Cms::uploadIsMissing('/uploads/test my photo.jpg'));
            $this->assertTrue(Cms::uploadIsMissing('/uploads/test%20other.jpg'));
            $this->assertTrue(Cms::uploadIsMissing('/uploads/%2e%2e/index.php'));
        } finally {
            File::delete($file);
        }
    }

    public function test_a_theme_font_is_preloaded_at_the_address_its_css_uses(): void
    {
        $this->seed();
        $this->assertTrue(ThemeManager::activate('editorial', false)['ok']);

        $this->get('/news')->assertOk()
            ->assertSee('theme-assets/editorial/fonts/literata-latin.woff2" as="font"', false)
            ->assertDontSee('.woff2?v=', false);
    }

    private function contrast(string $a, string $b): float
    {
        $lum = function (string $hex): float {
            $c = array_map(fn ($h) => hexdec($h) / 255, str_split(ltrim($hex, '#'), 2));
            $c = array_map(fn ($v) => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);

            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        [$hi, $lo] = [max($lum($a), $lum($b)), min($lum($a), $lum($b))];

        return ($hi + 0.05) / ($lo + 0.05);
    }

    public function test_built_in_themes_are_read_only_everywhere(): void
    {
        $this->seed();
        $admin = User::query()->where('role', User::ROLE_SUPER_ADMIN)->firstOrFail();
        $this->assertSame(['starter', 'editorial', 'storefront', 'showcase'], ThemeManager::BUILT_IN);

        foreach (ThemeManager::BUILT_IN as $slug) {
            $before = $this->fileHashes($slug);

            // The editor shows the files but offers no Save, only a way to duplicate.
            $this->actingAs($admin)->get("/admin/themes/{$slug}/editor")
                ->assertOk()
                ->assertSee(__('cms.studio.duplicate_to_edit'))
                ->assertDontSee(__('cms.studio.validate_save'));

            // Saving, deleting, AI bundles and duplicating onto its name are all refused.
            $this->actingAs($admin)->put("/admin/themes/{$slug}/editor", [
                'file' => 'templates/home.html',
                'content' => '<h1>Changed</h1>',
            ])->assertSessionHasErrors('theme');
            $this->actingAs($admin)->delete("/admin/themes/{$slug}")->assertSessionHasErrors('theme');
            $this->assertFalse(ThemeManager::applyBundle($slug, ['templates/home.html' => '<h1>AI</h1>'])['ok']);
            $this->assertFalse(ThemeManager::duplicate('starter', $slug, 'Copy')['ok']);

            // An old file snapshot cannot be restored into it either.
            $revision = Revision::record(Revision::TYPE_THEME_FILE, $slug.':templates/home.html', 'old', [
                'slug' => $slug, 'file' => 'templates/home.html', 'content' => '<h1>Old</h1>',
            ], $admin->id, 20);
            $this->actingAs($admin)->post(route('admin.revisions.restore', $revision))->assertSessionHasErrors('revision');

            // "Restore previous version" is refused too, even with an old backup lying around.
            $this->actingAs($admin)->post(route('admin.extensions.restore', ['theme', $slug]))->assertSessionHasErrors('restore');
            $this->expectExceptionThrown(fn () => ExtensionReplacer::restore('theme', $slug));

            $this->assertSame($before, $this->fileHashes($slug), "{$slug} files changed");
        }
    }

    public function test_an_uploaded_zip_using_a_built_in_name_installs_as_a_copy(): void
    {
        $this->seed();
        $admin = User::query()->where('role', User::ROLE_SUPER_ADMIN)->firstOrFail();
        $before = $this->fileHashes('editorial');
        $this->cleanupDirs[] = base_path('themes/editorial-custom');
        $this->cleanupDirs[] = public_path('theme-assets/editorial-custom');

        $path = storage_path('app/private/built-in-name-test.zip');
        $this->beforeApplicationDestroyed(fn () => File::delete($path));
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('theme.json', json_encode(['name' => 'Fake Editorial', 'slug' => 'editorial', 'version' => '9.9.9']));
        $zip->addFromString('templates/layout.html', '<html><body>{{{ slot.content }}}</body></html>');
        foreach (['home', 'posts-index', 'post-show', 'page-show'] as $t) {
            $zip->addFromString("templates/{$t}.html", '<h1>fake</h1>');
        }
        $zip->close();

        $this->actingAs($admin)->post('/admin/themes/upload', [
            'theme_zip' => new UploadedFile($path, 'theme.zip', 'application/zip', null, true),
        ])->assertSessionHasNoErrors();

        $this->assertDirectoryExists(base_path('themes/editorial-custom'));
        $this->assertSame($before, $this->fileHashes('editorial'));
    }

    public function test_a_built_in_theme_can_be_duplicated_and_the_copy_edited(): void
    {
        $this->seed();
        $admin = User::query()->where('role', User::ROLE_SUPER_ADMIN)->firstOrFail();
        $this->cleanupDirs[] = base_path('themes/my-editorial');
        $this->cleanupDirs[] = public_path('theme-assets/my-editorial');

        $this->actingAs($admin)->get('/admin/themes?duplicate=editorial')
            ->assertOk()
            ->assertSee('<option value="editorial" selected', false);

        $this->actingAs($admin)->post('/admin/themes/duplicate', [
            'source_slug' => 'editorial', 'new_slug' => 'my-editorial', 'new_name' => 'My Editorial',
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->put('/admin/themes/my-editorial/editor', [
            'file' => 'assets/css/style.css',
            'content' => 'body { color: #111; }',
        ])->assertSessionHasNoErrors();
        $this->assertSame('body { color: #111; }', File::get(base_path('themes/my-editorial/assets/css/style.css')));
    }

    private function expectExceptionThrown(callable $fn): void
    {
        try {
            $fn();
        } catch (\RuntimeException $e) {
            $this->assertSame(__('cms.studio.built_in_read_only'), $e->getMessage());

            return;
        }
        $this->fail('Expected the built-in theme to be refused.');
    }

    public function test_footer_text_in_other_scripts_is_cut_whole_and_links_are_kept(): void
    {
        $label = str_repeat('会员登记表格与年度会费缴付说明', 7);
        ThemeManager::saveFooterConfig(array_merge(ThemeManager::getFooterConfig(), [
            'links' => [['label' => $label, 'url' => 'https://example.org/form']],
            'description' => str_repeat('本会为非营利团体，所有捐款均可扣税。', 30),
        ]));
        Cms::flushMemoryCache();

        $description = (string) Cms::setting('footer_description');
        $this->assertTrue(mb_check_encoding($description, 'UTF-8'));
        $this->assertSame(400, mb_strlen($description));

        $links = json_decode((string) Cms::setting('footer_links'), true);
        $this->assertCount(1, $links);
        $this->assertSame(mb_substr($label, 0, 80), $links[0]['label']);
    }

    public function test_a_post_whose_image_file_was_deleted_shows_no_broken_image(): void
    {
        $this->seed();
        Cms::setSetting('active_theme', 'editorial', 'design');
        Cms::flushMemoryCache();
        $post = Post::query()->published()->firstOrFail();
        $post->forceFill(['featured_image' => '/uploads/2026/12/deleted-before-this-test.jpg'])->save();

        $this->assertNull($post->featuredImageUrl());
        $this->get($post->publicUrl())->assertOk()->assertDontSee('deleted-before-this-test.jpg');
        $this->get(route('news.index'))->assertOk()->assertDontSee('deleted-before-this-test.jpg');
    }

    public function test_an_upload_on_another_domain_is_never_treated_as_missing(): void
    {
        // Content copied from an old domain: its files are not on this disk, but may still load.
        $this->assertFalse(Cms::uploadIsMissing('https://old-domain.example/uploads/2026/12/photo.jpg'));
        $this->assertFalse(Cms::uploadIsMissing('//old-domain.example/uploads/2026/12/photo.jpg'));
        // The same file on this site's own address is checked.
        $own = rtrim((string) config('app.url'), '/').'/uploads/2026/12/not-on-this-disk.jpg';
        $this->assertTrue(Cms::uploadIsMissing($own));
        $this->assertTrue(Cms::uploadIsMissing('/uploads/2026/12/not-on-this-disk.jpg'));
    }

    public function test_shop_and_gallery_photos_whose_file_was_deleted_are_not_shown_broken(): void
    {
        $this->seed();
        Cms::setSetting('active_theme', 'showcase', 'design');
        Cms::setSetting('module_shop', '1', 'modules');
        Cms::setSetting('module_gallery', '1', 'modules');
        Cms::flushMemoryCache();

        $product = Product::create(['name' => 'Kuih Bahulu', 'slug' => 'kuih-bahulu', 'price_sen' => 1250, 'image_url' => '/uploads/2026/12/deleted-product-photo.jpg', 'stock_status' => Product::STOCK_IN_STOCK, 'is_active' => true]);
        $item = GalleryItem::create(['title' => 'Gotong-royong', 'image_url' => '/uploads/2026/12/deleted-gallery-photo.jpg', 'is_published' => true]);

        $this->assertSame('', $product->resolvedImageUrl());
        $this->assertSame('', $item->resolvedImageUrl());
        $this->get('/')->assertOk()->assertDontSee('deleted-gallery-photo.jpg');
    }
}

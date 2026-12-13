<?php

namespace Tests\Feature;

use App\Models\ContentBlock;
use App\Models\Media;
use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use App\Support\Cms;
use App\Support\HtmlSanitizer;
use App\Support\SiteMode;
use App\Support\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class DesignAndEditorEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
    }

    public function test_theme_assets_use_theme_assets_directory_to_avoid_htaccess_403(): void
    {
        $response = $this->get('/');
        $response->assertOk();
        $response->assertSee('/theme-assets/starter/css/style.css', false);
        $response->assertDontSee('/themes/starter/css/style.css', false);
    }

    public function test_installer_page_has_no_raw_translation_keys_and_seeds_business_articles(): void
    {
        Setting::query()->delete();
        User::query()->delete();
        Post::query()->delete();
        Cms::flushMemoryCache();

        $this->get('/install')
            ->assertOk()
            ->assertDontSee('cms.users.field_name')
            ->assertDontSee('cms.users.field_password_confirm')
            ->assertSee('Full Name')
            ->assertSee('Confirm Password');

        $this->post('/install', [
            'site_locale' => 'en',
            'site_mode' => SiteMode::MODE_BUSINESS,
            'site_title' => 'Sinar Digital',
            'site_tagline' => 'Modern Web Solutions',
            'admin_name' => 'Faris Admin',
            'admin_email' => 'faris@example.com',
            'admin_password' => 'Kopi-Sentral-2026',
            'admin_password_confirmation' => 'Kopi-Sentral-2026',
            'site_url' => 'https://kopisentral.test',
            'load_demo' => '1',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertGreaterThanOrEqual(2, Post::where('status', Post::STATUS_PUBLISHED)->count());
    }

    public function test_super_admin_sees_version_footer_while_client_editor_does_not(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $editor = User::where('email', 'client@example.com')->firstOrFail();

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSee('data-cms-admin-footer', false)
            ->assertSee('v'.config('cms.version'))
            ->assertSee(config('cms.github_url'));

        $this->actingAs($editor)->get('/admin')
            ->assertOk()
            ->assertDontSee('data-cms-admin-footer', false)
            ->assertDontSee(config('cms.github_url'));
    }

    public function test_dynamic_social_links_auto_detect_platform_names_and_render_on_frontend(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $this->assertSame('Threads', Cms::detectSocialPlatform('https://threads.net/@mudahcms'));
        $this->assertSame('Telegram', Cms::detectSocialPlatform('https://t.me/mudahcms'));
        $this->assertSame('Shopee', Cms::detectSocialPlatform('https://shopee.com.my/kedaisaya'));
        $this->assertSame('X (Twitter)', Cms::detectSocialPlatform('https://x.com/mudahcms'));

        $this->actingAs($admin)->put('/admin/settings', [
            'site_title' => 'Mudah Studio',
            'active_theme' => 'starter',
            'site_locale' => 'en',
            'social_links_present' => '1',
            'social_links' => [
                ['url' => 'https://threads.net/@mudahstudio', 'label' => ''],
                ['url' => 'https://t.me/mudahstudio', 'label' => ''],
                ['url' => 'https://shopee.com.my/mudahstudio', 'label' => 'My Shopee Store'],
            ],
        ])->assertRedirect(route('admin.settings.edit'));

        Cms::flushMemoryCache();
        $socials = Cms::socialLinks();
        $this->assertCount(3, $socials);
        $this->assertSame('Threads', $socials[0]['label']);
        $this->assertSame('Telegram', $socials[1]['label']);
        $this->assertSame('My Shopee Store', $socials[2]['label']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Threads')
            ->assertSee('Telegram')
            ->assertSee('My Shopee Store');
    }

    public function test_dual_google_fonts_auto_import_and_page_alignment_render_safely(): void
    {
        $editor = User::where('email', 'client@example.com')->firstOrFail();

        // Sanitizer extracts Google Font family from pasted Google Fonts URL and rejects malicious input
        $this->assertSame('Syne', ThemeManager::sanitizeGoogleFontName('https://fonts.googleapis.com/css2?family=Syne:wght@600;700&display=swap'));
        $this->assertSame('Plus Jakarta Sans', ThemeManager::sanitizeGoogleFontName('Plus Jakarta Sans'));
        $this->assertSame('', ThemeManager::sanitizeGoogleFontName('"><script>alert(1)</script>'));

        $this->actingAs($editor)->put('/admin/design', [
            'typo_layout_present' => '1',
            'heading_font' => 'Playfair Display',
            'heading_font_custom' => 'https://fonts.googleapis.com/css2?family=Syne:wght@500;700&display=swap',
            'body_font' => 'Plus Jakarta Sans',
            'body_font_custom' => '',
            'page_align' => 'center',
            'container_width' => '1320px',
            'tokens' => [
                'accent_color' => '#2563eb',
            ],
        ])->assertRedirect(route('admin.design.customize'));

        Cms::flushMemoryCache();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('https://fonts.googleapis.com/css2?', $html);
        $this->assertStringContainsString('family=Syne', $html);
        $this->assertStringContainsString('family=Plus+Jakarta+Sans', $html);
        $this->assertStringContainsString("--theme-heading-font: 'Syne',", $html);
        $this->assertStringContainsString("--theme-font: 'Plus Jakarta Sans',", $html);
        $this->assertStringContainsString('text-align: center;', $html);
        $this->assertStringContainsString('max-width: 1320px;', $html);
    }

    public function test_inline_richtext_preserves_safe_alignment_and_images_while_stripping_xss(): void
    {
        $editor = User::where('email', 'client@example.com')->firstOrFail();

        $dirty = '<h2 style="text-align: center; position: fixed;" onclick="alert(1)">Welcome</h2>'
            .'<p style="text-align: right;">Paragraph 1 with <a href="https://example.com">link</a></p>'
            .'<p><img src="/uploads/2026/12/banner.jpg" onerror="alert(1)"></p>'
            .'<script>alert("xss")</script>';

        $clean = HtmlSanitizer::sanitize($dirty);

        $this->assertStringContainsString('style="text-align: center;"', $clean);
        $this->assertStringContainsString('style="text-align: right;"', $clean);
        $this->assertStringContainsString('<img src="/uploads/2026/12/banner.jpg"', $clean);
        $this->assertStringNotContainsString('position: fixed', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('<script>', $clean);

        // Save via inline API endpoint
        $this->actingAs($editor)->patchJson('/cms-api/blocks', [
            'blocks' => [
                [
                    'key' => 'home.hero_subtitle',
                    'type' => ContentBlock::TYPE_RICHTEXT,
                    'content' => '<p style="text-align: center;">Line 1</p><p>Line 2</p>',
                ],
            ],
        ])->assertOk();

        Cms::flushMemoryCache();
        $this->get('/')
            ->assertOk()
            ->assertSee('style="text-align: center;"', false)
            ->assertSee('Line 2');
    }

    public function test_media_relative_url_respects_cpanel_subfolder_prefix(): void
    {
        $request = Request::create(
            'https://dhiyafaris.com/web/admin/media',
            'GET',
            [],
            [],
            [],
            [
                'SCRIPT_NAME' => '/web/index.php',
                'PHP_SELF' => '/web/index.php',
                'SCRIPT_FILENAME' => public_path('index.php'),
                'REQUEST_URI' => '/web/admin/media',
            ]
        );
        $this->app->instance('request', $request);

        $media = new Media(['path' => 'uploads/2026/12/photo.jpg']);
        $this->assertSame('/web/uploads/2026/12/photo.jpg', $media->relativeUrl());
    }

    public function test_super_admin_can_toggle_active_modules_and_sidebar_hides_disabled_modules(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $editor = User::where('email', 'client@example.com')->firstOrFail();

        // Super Admin enables Shop & Gallery, disables Bio Links & Blog
        $this->actingAs($admin)->put('/admin/settings', [
            'site_title' => 'All-in-One Site',
            'active_theme' => 'starter',
            'site_locale' => 'en',
            'modules_settings_present' => '1',
            'module_shop' => '1',
            'module_gallery' => '1',
        ])->assertRedirect(route('admin.settings.edit'));

        Cms::flushMemoryCache();
        $this->assertTrue(Cms::moduleEnabled('shop'));
        $this->assertTrue(Cms::moduleEnabled('gallery'));
        $this->assertFalse(Cms::moduleEnabled('bio_links'));
        $this->assertFalse(Cms::moduleEnabled('blog'));

        // Sidebar shows enabled modules, hides disabled modules & legacy Inline Content Blocks
        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSee(route('admin.products.index'), false)
            ->assertSee(route('admin.gallery.index'), false)
            ->assertDontSee(route('admin.bio-links.index'), false)
            ->assertDontSee(route('admin.blocks.index'), false);

        // Client/Editor cannot toggle modules via Settings
        $this->actingAs($editor)->put('/admin/settings', [
            'site_title' => 'All-in-One Site',
            'modules_settings_present' => '1',
            'module_bio_links' => '1',
        ])->assertRedirect(route('admin.settings.edit'));

        Cms::flushMemoryCache();
        $this->assertFalse(Cms::moduleEnabled('bio_links'));
    }
}

<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Post;
use App\Models\Revision;
use App\Models\User;
use App\Support\Cms;
use App\Support\PageBuilder\SectionCatalog;
use App\Support\PageBuilder\SectionRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class VisualPageBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
    }

    public function test_visual_builder_bootstraps_home_saves_sanitized_sections_and_renders_live(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        // Opening /admin/builder auto-creates the Home page with starter sections
        $redirect = $this->actingAs($admin)->get('/admin/builder');
        $homePage = Page::where('is_home', true)->firstOrFail();
        $redirect->assertRedirect(route('admin.builder.edit', $homePage));

        // Builder studio renders 3-tab interface cleanly
        $this->actingAs($admin)
            ->get(route('admin.builder.edit', $homePage))
            ->assertOk()
            ->assertSee('builder-preview-iframe', false)
            ->assertSee('data-add-section="hero"', false)
            ->assertSee('data-add-section="products"', false)
            ->assertSee('data-add-section="gallery"', false);

        // Save custom mixed sections (Hero + RichText + Video + FAQ + Contact Form) with XSS attempts
        $sectionsPayload = [
            [
                'id' => 'sec_hero1',
                'type' => 'hero',
                'data' => [
                    'eyebrow' => 'ALL IN ONE',
                    'title' => 'Unified Studio Hero',
                    'body' => '<p style="text-align: center;">First paragraph</p><p>Second paragraph</p><script>alert(1)</script>',
                    'button_label' => 'WhatsApp Now',
                    'button_url' => 'https://wa.me/60123456789',
                    'bg' => 'default',
                    'align' => 'center',
                    'padding' => 'spacious',
                ],
            ],
            [
                'id' => 'sec_vid1',
                'type' => 'video',
                'data' => [
                    'title' => 'Product Tour',
                    'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                    'bg' => 'tint',
                    'align' => 'center',
                    'padding' => 'normal',
                ],
            ],
            [
                'id' => 'sec_faq1',
                'type' => 'faq',
                'data' => [
                    'title' => 'Common Questions',
                    'items' => [
                        ['question' => 'Does it work on cPanel?', 'answer' => '<p>Yes, zero terminal needed!</p>'],
                    ],
                ],
            ],
        ];

        $this->actingAs($admin)
            ->putJson(route('admin.builder.save', $homePage), [
                'title' => 'Home',
                'status' => Page::STATUS_PUBLISHED,
                'sections' => $sectionsPayload,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        // Live preview endpoint returns rendered HTML
        $this->actingAs($admin)
            ->post(route('admin.builder.preview', $homePage), ['sections' => $sectionsPayload])
            ->assertOk()
            ->assertSee('Unified Studio Hero')
            ->assertSee('data-builder-section="sec_hero1"', false);

        // Live public homepage renders built sections, sanitized HTML, and safe YouTube embed
        auth()->logout();
        $this->get('/')
            ->assertOk()
            ->assertSee('Unified Studio Hero')
            ->assertSee('Second paragraph')
            ->assertSee('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertSee('Does it work on cPanel?')
            ->assertDontSee('<script>alert(1)</script>', false);

        // Homepage cannot be deleted
        $this->actingAs($admin)
            ->delete(route('admin.pages.destroy', $homePage))
            ->assertSessionHasErrors('page');
        $this->assertDatabaseHas('pages', ['id' => $homePage->id]);
    }

    public function test_opening_the_builder_keeps_the_theme_home_page_live_until_published(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->assertNull(Page::where('is_home', true)->first(), 'the site starts on the theme home page');
        $this->get('/')->assertOk()->assertDontSee('data-section-id=', false);

        // Opening the builder starts a home page, but only as a draft.
        $this->actingAs($admin)->get('/admin/builder')->assertRedirect();
        $homePage = Page::where('is_home', true)->firstOrFail();
        $this->assertSame(Page::STATUS_DRAFT, $homePage->status);
        // Signed-in users see it, marked as a draft.
        $this->get('/')->assertOk()->assertSee('data-section-id=', false)->assertSee(__('cms.builder.draft_bar_note'));

        // Visitors still get the theme home page.
        auth()->logout();
        $this->get('/')->assertOk()->assertDontSee('data-section-id=', false);

        // Once the page is set live and saved, visitors see it.
        $this->actingAs($admin)
            ->putJson(route('admin.builder.save', $homePage), [
                'title' => 'Home',
                'status' => Page::STATUS_PUBLISHED,
                'sections' => $homePage->sections(),
            ])
            ->assertOk();
        $this->get('/')->assertOk()->assertDontSee(__('cms.builder.draft_bar_note'));
        auth()->logout();
        $this->get('/')->assertOk()->assertSee('data-section-id=', false);
    }

    public function test_super_admin_can_lock_section_structure_for_client_editor(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $editor = User::where('email', 'client@example.com')->firstOrFail();

        // Create a page with 2 sections
        $initialSections = [
            SectionCatalog::make('hero', ['title' => 'Original Hero', 'bg' => 'dark', 'align' => 'center']),
            SectionCatalog::make('richtext', ['title' => 'About', 'body' => '<p>Original body</p>', 'bg' => 'tint']),
        ];
        $page = Page::create([
            'title' => 'Client Landing',
            'slug' => 'client-landing',
            'body' => '',
            'sections_json' => json_encode($initialSections),
            'status' => Page::STATUS_PUBLISHED,
            'show_in_nav' => true,
            'is_home' => false,
            'nav_order' => 5,
            'author_id' => $admin->id,
        ]);

        // Super Admin enables Client Structure Lock in Site Settings
        $this->actingAs($admin)->put('/admin/settings', [
            'site_title' => 'Agency Client Site',
            'active_theme' => 'starter',
            'site_locale' => 'en',
            'technical_settings_present' => '1',
            'lock_section_structure' => '1',
        ])->assertRedirect(route('admin.settings.edit'));

        Cms::flushMemoryCache();
        $this->assertSame('1', Cms::setting('lock_section_structure'));

        // Client sees locked UI (no Add tab) & cannot create blueprint page or apply blueprint
        $this->actingAs($editor)
            ->get(route('admin.builder.edit', $page))
            ->assertOk()
            ->assertDontSee('id="tab-panel-add"', false)
            ->assertSee('Section layout is locked by Super Admin');

        $this->actingAs($editor)
            ->post(route('admin.builder.create-page'), ['title' => 'Rogue Page', 'blueprint' => 'blank'])
            ->assertForbidden();

        $this->actingAs($editor)
            ->postJson(route('admin.builder.blueprint', $page), ['blueprint' => 'landing'])
            ->assertForbidden();

        // Client tries to edit Hero text AND maliciously delete section 2 + add a 3rd section + change bg to accent
        $tampered = [
            [
                'id' => $initialSections[0]['id'],
                'type' => 'hero',
                'data' => [
                    'title' => 'Client Updated Hero',
                    'bg' => 'accent',
                    'align' => 'right',
                ],
            ],
            SectionCatalog::make('pricing', ['title' => 'Injected Pricing']),
        ];

        $this->actingAs($editor)
            ->putJson(route('admin.builder.save', $page), [
                'title' => 'Client Landing',
                'slug' => 'client-landing',
                'status' => Page::STATUS_PUBLISHED,
                'sections' => $tampered,
            ])
            ->assertOk();

        $page->refresh();
        $saved = $page->sections();

        // Server strictly preserved original 2 sections, IDs, types & structural styles — ONLY text changed!
        $this->assertCount(2, $saved);
        $this->assertSame($initialSections[0]['id'], $saved[0]['id']);
        $this->assertSame('hero', $saved[0]['type']);
        $this->assertSame('Client Updated Hero', $saved[0]['data']['title']);
        $this->assertSame('dark', $saved[0]['data']['bg']);
        $this->assertSame('center', $saved[0]['data']['align']);
        $this->assertSame($initialSections[1]['id'], $saved[1]['id']);
        $this->assertSame('richtext', $saved[1]['type']);
    }

    public function test_universal_mood_preset_and_revision_rollback_work_end_to_end(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        // Apply Editorial Minimal mood preset -> sets Playfair Display, Inter, centered header & soft buttons
        $this->actingAs($admin)
            ->post(route('admin.design.preset'), ['preset' => 'editorial_minimal'])
            ->assertRedirect(route('admin.design.customize'));

        Cms::flushMemoryCache();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('Playfair+Display', $html);
        $this->assertStringContainsString('.site-header .header-inner { flex-direction: column;', $html);
        $this->assertStringContainsString('--theme-btn-radius: 6px;', $html);

        // Verify Revision rollback restores visual sections
        $page = Page::create([
            'title' => 'Rollback Page',
            'slug' => 'rollback-page',
            'body' => '',
            'sections_json' => json_encode([SectionCatalog::make('heading', ['title' => 'Version Alpha'])]),
            'status' => Page::STATUS_PUBLISHED,
            'show_in_nav' => false,
            'author_id' => $admin->id,
        ]);

        $this->actingAs($admin)->putJson(route('admin.builder.save', $page), [
            'title' => 'Rollback Page',
            'slug' => 'rollback-page',
            'status' => Page::STATUS_PUBLISHED,
            'sections' => [SectionCatalog::make('heading', ['title' => 'Version Mistake'])],
        ])->assertOk();

        $rev = Revision::where('resource_type', Revision::TYPE_PAGE)
            ->where('resource_key', (string) $page->id)
            ->latest('id')
            ->firstOrFail();

        $this->actingAs($admin)->post(route('admin.revisions.restore', $rev))->assertRedirect();
        $page->refresh();
        $this->assertSame('Version Alpha', $page->sections()[0]['data']['title']);
    }

    public function test_zero_terminal_upgrade_zip_excludes_env_and_sqlite_and_system_migrate_is_super_admin_only(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $editor = User::where('email', 'client@example.com')->firstOrFail();

        // Client cannot trigger Run Database Updates
        $this->actingAs($editor)->post(route('admin.system.migrate'))->assertForbidden();

        // Super Admin can run zero-terminal Database Updates
        $this->actingAs($admin)
            ->post(route('admin.system.migrate'))
            ->assertRedirect(route('admin.system.index'))
            ->assertSessionHas('success');

        // Verify --upgrade ZIP excludes .env and database/database.sqlite
        $zipPath = storage_path('app/test-upgrade-package.zip');
        @unlink($zipPath);

        // Leftovers that must never ship: a staging folder, a site upload, a tool's dot-folder.
        $leftovers = [
            storage_path('app/private/staging-theme-packtest/backdoor.txt'),
            public_path('uploads/packtest.jpg'),
            base_path('.packtest-tool/settings.json'),
        ];
        foreach ($leftovers as $file) {
            File::ensureDirectoryExists(dirname($file));
            File::put($file, 'x');
        }

        try {
            $this->artisan('cms:package-cpanel', ['--upgrade' => true, '--output' => $zipPath])
                ->assertSuccessful();

            $this->assertFileExists($zipPath);

            $zip = new ZipArchive;
            $this->assertTrue($zip->open($zipPath) === true);
            $this->assertFalse($zip->locateName('.env'));
            $this->assertFalse($zip->locateName('database/database.sqlite'));
            $this->assertNotFalse($zip->locateName('themes/starter/theme.json'));
            $this->assertNotFalse($zip->locateName('public/cms-assets/builder.js'));
            // The uploads rules file is updated, the uploads themselves are not.
            $this->assertNotFalse($zip->locateName('public/uploads/.htaccess'));
            $this->assertFalse($zip->locateName('public/uploads/packtest.jpg'));
            $this->assertFalse($zip->locateName('storage/app/private/staging-theme-packtest/backdoor.txt'));
            $this->assertFalse($zip->locateName('.packtest-tool/settings.json'));
            $zip->close();
        } finally {
            File::delete($leftovers);
            File::deleteDirectory(storage_path('app/private/staging-theme-packtest'));
            File::deleteDirectory(base_path('.packtest-tool'));
        }

        File::delete($zipPath);
    }

    public function test_hide_header_footer_toggles_footer_has_no_admin_link_and_blueprint_enables_modules(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        // Footer on public site must NOT expose an Admin link
        $this->get('/')
            ->assertOk()
            ->assertDontSee('footer-admin-link', false);

        // Disable shop & gallery modules, then load blueprints -> only saving their sections turns them on
        Cms::setSetting('module_shop', '0', 'modules');
        Cms::setSetting('module_gallery', '0', 'modules');
        Cms::flushMemoryCache();

        $this->actingAs($admin)->get('/admin/builder');
        $homePage = Page::where('is_home', true)->firstOrFail();

        foreach (['ecommerce' => 'shop', 'gallery' => 'gallery'] as $blueprint => $module) {
            $loaded = $this->actingAs($admin)
                ->postJson(route('admin.builder.blueprint', $homePage), ['blueprint' => $blueprint])
                ->assertOk()
                ->assertJsonPath('hide_header', false);
            Cms::flushMemoryCache();
            $this->assertFalse(Cms::moduleEnabled($module));

            $this->actingAs($admin)
                ->putJson(route('admin.builder.save', $homePage), ['title' => 'Home', 'status' => Page::STATUS_PUBLISHED, 'sections' => $loaded->json('sections')])
                ->assertOk();
            Cms::flushMemoryCache();
            $this->assertTrue(Cms::moduleEnabled($module));
        }

        // Link-in-Bio blueprint recommends hiding header & footer, and saving persists it
        $bioRes = $this->actingAs($admin)
            ->postJson(route('admin.builder.blueprint', $homePage), ['blueprint' => 'link-in-bio'])
            ->assertOk()
            ->assertJsonPath('hide_header', true)
            ->assertJsonPath('hide_footer', true);

        $this->actingAs($admin)
            ->putJson(route('admin.builder.save', $homePage), [
                'title' => 'Home',
                'status' => Page::STATUS_PUBLISHED,
                'hide_header' => true,
                'hide_footer' => true,
                'sections' => $bioRes->json('sections'),
            ])
            ->assertOk()
            ->assertJsonPath('page.hide_header', true)
            ->assertJsonPath('page.hide_footer', true);

        auth()->logout();
        $this->get('/')
            ->assertOk()
            ->assertDontSee('<header class="site-header">', false)
            ->assertDontSee('<footer class="site-footer">', false);
    }

    public function test_lists_where_text_belongs_count_as_empty(): void
    {
        $bad = [['x']];
        $sections = [['type' => $bad, 'id' => 'a', 'data' => []]];
        foreach (array_keys(SectionCatalog::definitions()) as $type) {
            $item = array_fill_keys(['icon', 'title', 'text', 'name', 'price', 'badge', 'features', 'button_label', 'button_url', 'value', 'label', 'quote', 'author', 'role', 'question', 'answer', 'image', 'category', 'caption', 'subtitle', 'url'], $bad);
            $sections[] = ['type' => $type, 'id' => $bad, 'data' => ['items' => [$item], 'bg' => $bad, 'cols' => $bad, 'limit' => $bad] + array_fill_keys(['eyebrow', 'title', 'body', 'subtitle', 'image', 'button_url', 'video_url', 'layout'], $bad)];
        }
        $clean = SectionCatalog::sanitizeSections($sections);
        $this->assertCount(count($sections) - 1, $clean);
        $this->assertSame('', $clean[0]['data']['title']);
        $this->assertStringNotContainsString('Array', json_encode($clean));
        $this->assertNotSame('', SectionRenderer::render($clean));
    }

    public function test_articles_without_a_photo_show_the_first_letter_in_any_script(): void
    {
        Post::query()->delete();
        Post::create(['title' => '新年快乐', 'slug' => 'cny', 'body' => 'x', 'status' => 'published', 'published_at' => now()->subHour()]);
        $html = SectionRenderer::render([['id' => 'n', 'type' => 'latest_news', 'data' => ['title' => 'News', 'limit' => 3]]]);
        $this->assertStringContainsString('<div class="mc-news-fallback">新</div>', $html);
    }
}

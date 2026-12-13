<?php

namespace Tests\Feature;

use App\Models\ContentBlock;
use App\Models\FormSubmission;
use App\Models\Page;
use App\Models\PageView;
use App\Models\Revision;
use App\Models\User;
use App\Support\AddonManager;
use App\Support\Cms;
use App\Support\ExtensionSecurityScanner;
use App\Support\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class SafeExtensionSystemTest extends TestCase
{
    use RefreshDatabase;

    private array $cleanupDirs = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cms::flushMemoryCache();
        AddonManager::flushCache();
        $this->seed();
    }

    protected function tearDown(): void
    {
        foreach ($this->cleanupDirs as $dir) {
            if (File::isDirectory($dir)) {
                File::deleteDirectory($dir);
            }
        }
        parent::tearDown();
    }

    public function test_starter_theme_passes_zero_php_security_scanner_and_renders_addons(): void
    {
        $scan = ExtensionSecurityScanner::validateThemeDirectory(base_path('themes/starter'));
        $this->assertTrue($scan['valid'], implode('; ', $scan['errors']));

        $res = $this->get('/');
        $res->assertOk();
        $res->assertSee('Send Us a Message');          // contact-form active
        $res->assertSee('cms-addon-wa-float');         // whatsapp-float active
    }

    public function test_theme_security_scanner_blocks_php_injection_and_broken_syntax_in_editor(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        // Duplicate starter into temporary custom theme
        $slug = 'test-custom-theme';
        $this->cleanupDirs[] = base_path('themes/'.$slug);
        $this->cleanupDirs[] = public_path('theme-assets/'.$slug);

        $this->actingAs($admin)->post('/admin/themes/duplicate', [
            'source_slug' => 'starter',
            'new_slug' => $slug,
            'new_name' => 'Test Custom Theme',
        ])->assertRedirect();

        $this->assertDirectoryExists(base_path('themes/'.$slug));

        // Attempt 1: Inject <?php into HTML template -> MUST be blocked
        $this->actingAs($admin)->put("/admin/themes/{$slug}/editor", [
            'file' => 'templates/home.html',
            'content' => '<h1>Hello <?php system("id"); ?></h1>',
        ])->assertSessionHasErrors('content');

        // Attempt 2: Unbalanced template tag -> MUST be blocked
        $this->actingAs($admin)->put("/admin/themes/{$slug}/editor", [
            'file' => 'templates/home.html',
            'content' => '{{#if site.title}}<h1>Broken</h1>',
        ])->assertSessionHasErrors('content');

        // Attempt 3: Valid Zero-PHP HTML save -> Succeeds AND records revision snapshot
        $this->actingAs($admin)->put("/admin/themes/{$slug}/editor", [
            'file' => 'templates/home.html',
            'content' => '<section><h1>Safe Custom Home</h1></section>',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('revisions', [
            'resource_type' => Revision::TYPE_THEME_FILE,
            'resource_key' => $slug.':templates/home.html',
        ]);

        // Activate custom theme and confirm live render
        $this->actingAs($admin)->post("/admin/themes/{$slug}/activate")->assertRedirect();
        Cms::flushMemoryCache();
        $this->get('/')->assertOk()->assertSee('Safe Custom Home');

        // Auto-Fallback safety net: if custom theme template breaks on disk, fallback to starter seamlessly
        File::delete(base_path("themes/{$slug}/templates/home.html"));
        $this->get('/')->assertOk()->assertSee('Why Clients Choose to Work With Us');
    }

    public function test_malicious_zip_uploads_with_php_or_js_are_rejected(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        // Create malicious Theme ZIP containing a PHP shell
        $badThemeZip = storage_path('app/private/bad-theme.zip');
        File::ensureDirectoryExists(dirname($badThemeZip));
        $zip = new ZipArchive();
        $zip->open($badThemeZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('theme.json', json_encode(['name' => 'Evil', 'version' => '1.0.0']));
        $zip->addFromString('templates/layout.html', '<html><body>{{{ slot.content }}}</body></html>');
        $zip->addFromString('templates/home.html', '<h1>Hi</h1>');
        $zip->addFromString('templates/posts-index.html', '<h1>News</h1>');
        $zip->addFromString('templates/post-show.html', '<h1>Post</h1>');
        $zip->addFromString('templates/page-show.html', '<h1>Page</h1>');
        $zip->addFromString('backdoor.php', '<?php echo 1;');
        $zip->close();

        $this->actingAs($admin)->post('/admin/themes/upload', [
            'theme_zip' => new UploadedFile($badThemeZip, 'bad-theme.zip', 'application/zip', null, true),
        ])->assertSessionHasErrors('theme_zip');
        @unlink($badThemeZip);

        // Create malicious Add-on ZIP containing a .js file & <script>
        $badAddonZip = storage_path('app/private/bad-addon.zip');
        $zip2 = new ZipArchive();
        $zip2->open($badAddonZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip2->addFromString('addon.json', json_encode(['name' => 'Evil Addon', 'version' => '1.0.0', 'slots' => ['shortcode']]));
        $zip2->addFromString('template.html', '<div><script>alert(1)</script></div>');
        $zip2->addFromString('evil.js', 'alert(1)');
        $zip2->close();

        $this->actingAs($admin)->post('/admin/addons/upload', [
            'addon_zip' => new UploadedFile($badAddonZip, 'bad-addon.zip', 'application/zip', null, true),
        ])->assertSessionHasErrors('addon_zip');
        @unlink($badAddonZip);
    }

    public function test_editor_can_customize_design_tokens_and_toggle_addons_but_cannot_touch_code(): void
    {
        $editor = User::where('email', 'client@example.com')->firstOrFail();

        // Editor CAN open Design Customizer and change brand color
        $this->actingAs($editor)->get('/admin/design')->assertOk();
        $this->actingAs($editor)->put('/admin/design', [
            'tokens' => [
                'accent_color' => '#059669',
                'accent_dark' => '#047857',
            ],
        ])->assertRedirect(route('admin.design.customize'));

        Cms::flushMemoryCache();
        $this->get('/')->assertSee('--theme-accent: #059669;', false);

        // Editor CAN toggle an installed add-on (announcement-bar) & update its settings
        $this->actingAs($editor)->get('/admin/addons')->assertOk();
        $this->actingAs($editor)->post('/admin/addons/announcement-bar/toggle')->assertRedirect();
        $this->actingAs($editor)->put('/admin/addons/announcement-bar/settings', [
            'config' => [
                'message' => 'Hari Raya Promo 20% Off!',
                'link_label' => 'See Offer',
                'link_url' => '/services',
                'bg_color' => '#0f172a',
                'text_color' => '#ffffff',
            ],
        ])->assertRedirect();

        AddonManager::flushCache();
        $this->get('/')->assertSee('Hari Raya Promo 20% Off!');

        // Editor CANNOT access Theme Studio code, Add-on code editor, or ZIP upload routes
        $this->actingAs($editor)->get('/admin/themes')->assertForbidden();
        $this->actingAs($editor)->get('/admin/themes/starter/editor')->assertForbidden();
        $this->actingAs($editor)->get('/admin/addons/announcement-bar/editor')->assertForbidden();
        $this->actingAs($editor)->post('/admin/addons/create', ['slug' => 'x', 'name' => 'X', 'slot' => 'shortcode'])->assertForbidden();
    }

    public function test_declarative_zero_php_contact_form_honeypot_and_shortcode_expansion(): void
    {
        $editor = User::where('email', 'client@example.com')->firstOrFail();

        // Embed [addon:contact-form] shortcode in a Custom Page
        Page::create([
            'title' => 'Contact Us',
            'slug' => 'contact-us',
            'body' => '<p>Get in touch:</p><p>[addon:contact-form]</p>',
            'status' => Page::STATUS_PUBLISHED,
            'show_in_nav' => true,
            'nav_order' => 3,
        ]);

        $this->get('/contact-us')->assertOk()->assertSee('Send Us a Message');

        // Bot submission with honeypot filled -> silently accepted, NOT saved in SQLite
        $this->post('/cms-forms/contact-form', [
            '_hp_website' => 'https://spam-bot.example',
            'name' => 'Spammer',
            'email' => 'bot@spam.test',
            'message' => 'Buy spam',
        ])->assertRedirect();
        $this->assertSame(0, FormSubmission::count());

        // Real visitor submission -> saved in SQLite Form Inbox
        $this->post('/cms-forms/contact-form', [
            '_hp_website' => '',
            'name' => 'Aiman Hakim',
            'email' => 'aiman@example.com',
            'phone' => '012-3456789',
            'message' => 'I would like a quote for a company website.',
        ])->assertRedirect();

        $this->assertSame(1, FormSubmission::count());
        $this->actingAs($editor)->get('/admin/submissions')
            ->assertOk()
            ->assertSee('Aiman Hakim')
            ->assertSee('I would like a quote for a company website.');
    }

    public function test_auto_version_history_rollback_and_cookie_free_privacy_analytics(): void
    {
        $editor = User::where('email', 'client@example.com')->firstOrFail();

        // 1. Version History & 1-Click Rollback on Inline Content Block
        $this->actingAs($editor)->patchJson('/cms-api/blocks', [
            'blocks' => [
                ['key' => 'home.hero_title', 'type' => ContentBlock::TYPE_TEXT, 'content' => 'Version One Title'],
            ],
        ])->assertOk();

        $this->actingAs($editor)->patchJson('/cms-api/blocks', [
            'blocks' => [
                ['key' => 'home.hero_title', 'type' => ContentBlock::TYPE_TEXT, 'content' => 'Mistake Title'],
            ],
        ])->assertOk();

        $rev = Revision::where('resource_type', Revision::TYPE_BLOCK)
            ->where('resource_key', 'home.hero_title')
            ->latest('id')
            ->firstOrFail();

        $this->actingAs($editor)->post(route('admin.revisions.restore', $rev))->assertRedirect();
        Cms::flushMemoryCache();
        $this->assertSame('Version One Title', Cms::text('home.hero_title'));

        // 2. Cookie-Free Privacy Analytics records public guest visits only
        auth()->logout();
        PageView::truncate();
        $this->get('/')->assertOk();
        $this->get('/about-us')->assertOk();
        $this->assertSame(2, (int) PageView::sum('views'));

        // Logged-in editor visit should NOT inflate visitor analytics
        $this->actingAs($editor)->get('/')->assertOk();
        $this->assertSame(2, (int) PageView::sum('views'));

        $this->actingAs($editor)->get('/admin/analytics')->assertOk()->assertSee('/about-us');
    }

    public function test_cli_generators_create_valid_zero_php_theme_and_addon(): void
    {
        $themeSlug = 'cli-test-theme';
        $addonSlug = 'cli-test-addon';
        $this->cleanupDirs[] = base_path('themes/'.$themeSlug);
        $this->cleanupDirs[] = public_path('theme-assets/'.$themeSlug);
        $this->cleanupDirs[] = base_path('addons/'.$addonSlug);

        $this->artisan('cms:make-theme', ['slug' => $themeSlug, '--name' => 'CLI Theme'])
            ->assertSuccessful();
        $this->artisan('cms:make-addon', ['slug' => $addonSlug, '--name' => 'CLI Addon', '--slot' => 'shortcode'])
            ->assertSuccessful();

        $themeScan = ExtensionSecurityScanner::validateThemeDirectory(base_path('themes/'.$themeSlug));
        $addonScan = ExtensionSecurityScanner::validateAddonDirectory(base_path('addons/'.$addonSlug));

        $this->assertTrue($themeScan['valid'], implode('; ', $themeScan['errors']));
        $this->assertTrue($addonScan['valid'], implode('; ', $addonScan['errors']));
    }

    public function test_banned_files_are_refused_from_the_zip_list_before_anything_is_unpacked(): void
    {
        $zipPath = storage_path('framework/testing/early-'.uniqid().'.zip');
        File::ensureDirectoryExists(dirname($zipPath));
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('shell.php', 'not really php');
        $zip->addFromString('assets/logo.php.png', 'x');
        $zip->close();

        try {
            $result = ExtensionSecurityScanner::stageAndValidateZip($zipPath, 'theme');
        } finally {
            @unlink($zipPath);
        }

        $this->assertFalse($result['valid']);
        $this->assertNull($result['staging_dir']);
        // Only the file-name problems: the archive was never unpacked, so its
        // (missing) theme.json was never even looked at.
        $this->assertCount(2, $result['errors']);
        $this->assertStringContainsString('shell.php', $result['errors'][0]);
        $this->assertStringContainsString('logo.php.png', $result['errors'][1]);
    }

    public function test_studio_file_edits_refuse_php_double_extensions(): void
    {
        $this->assertNotSame([], ExtensionSecurityScanner::validateSingleFile('theme', 'assets/shell.php.css', 'body{}'));
        $this->assertSame([], ExtensionSecurityScanner::validateSingleFile('theme', 'assets/site.css', 'body{}'));
    }
}

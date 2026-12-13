<?php

namespace Tests\Feature;

use App\Models\BioLink;
use App\Models\Media;
use App\Models\User;
use App\Support\Cms;
use App\Support\HtmlSanitizer;
use App\Support\PageBuilder\SectionCatalog;
use App\Support\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class UploadAndUrlHardeningTest extends TestCase
{
    use RefreshDatabase;

    /** Smallest valid 1x1 GIF. */
    private const GIF_1PX = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
        $this->editor = User::where('email', 'client@example.com')->firstOrFail();
    }

    protected function tearDown(): void
    {
        foreach (Media::all() as $media) {
            File::delete(public_path($media->path));
        }

        parent::tearDown();
    }

    public function test_upload_is_named_after_detected_type_not_client_extension(): void
    {
        // A real temp file, so the type is detected from content like a real browser upload.
        $tmp = tempnam(sys_get_temp_dir(), 'mc-up');
        file_put_contents($tmp, base64_decode(self::GIF_1PX).'<script>alert(document.domain)</script>');
        $file = new UploadedFile($tmp, 'evil.html', null, null, true);

        $this->actingAs($this->editor)
            ->post('/admin/media', ['files' => [$file]])
            ->assertRedirect('/admin/media');

        $media = Media::latest('id')->firstOrFail();
        $this->assertStringEndsWith('.gif', $media->filename);
        $this->assertStringNotContainsString('.html', $media->path);
        $this->assertFileExists(public_path($media->path));
    }

    public function test_link_allowlist_blocks_script_and_off_site_tricks(): void
    {
        foreach (["java\tscript:alert(1)", "\x01javascript:alert(1)", 'javascript:alert(1)', 'data:text/html,x', '//evil.com', '/\\evil.com', 'vbscript:x', 'http://'] as $bad) {
            $this->assertSame('', HtmlSanitizer::sanitizeLinkUrl($bad), json_encode($bad));
            $this->assertSame('', SectionCatalog::sanitizeUrl($bad), json_encode($bad));
        }

        foreach (['/about', '#contact', 'https://example.com/a?b=1', 'mailto:hi@example.com', 'tel:+60123456789'] as $good) {
            $this->assertSame($good, HtmlSanitizer::sanitizeLinkUrl($good));
        }

        $this->assertSame('', HtmlSanitizer::sanitizeImageUrl('/\\evil.com/x.png'));
        $this->assertSame('', HtmlSanitizer::sanitizeImageUrl('data:image/svg+xml,<svg onload=alert(1)>'));
    }

    public function test_footer_links_and_logo_reject_script_urls_on_save_and_read(): void
    {
        ThemeManager::saveFooterConfig([
            'logo_mode' => 'custom',
            'logo_url' => 'javascript:alert(1)',
            'links' => [
                ['label' => 'Tab trick', 'url' => "java\tscript:alert(1)"],
                ['label' => 'Control trick', 'url' => "\x01javascript:alert(1)"],
                ['label' => 'About', 'url' => '/about'],
            ],
        ]);
        Cms::flushMemoryCache();

        $footer = ThemeManager::getFooterConfig();
        $this->assertSame('', $footer['logo_url']);
        $this->assertSame([['label' => 'About', 'url' => '/about', 'new_tab' => false]], $footer['links']);

        // Links stored before this fix are filtered when read.
        Cms::setSetting('footer_links', json_encode([['label' => 'Old', 'url' => "java\tscript:alert(1)"]]), 'footer');
        Cms::flushMemoryCache();
        $this->assertSame([], ThemeManager::getFooterConfig()['links']);
    }

    public function test_bio_links_cannot_become_an_open_redirect(): void
    {
        $this->actingAs($this->editor)
            ->post('/admin/bio-links', [
                'title' => 'Bad',
                'url' => '//evil.com',
                'button_style' => BioLink::STYLE_DEFAULT,
                'sort_order' => 1,
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('url');

        $legacy = BioLink::create([
            'title' => 'Legacy',
            'url' => '/\\evil.com',
            'button_style' => BioLink::STYLE_DEFAULT,
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $this->get("/go/{$legacy->id}")->assertNotFound();

        $good = BioLink::create([
            'title' => 'Shop',
            'url' => 'https://shopee.com.my/example',
            'button_style' => BioLink::STYLE_DEFAULT,
            'sort_order' => 2,
            'is_active' => true,
        ]);
        $this->get("/go/{$good->id}")->assertRedirect('https://shopee.com.my/example');
    }

    public function test_uploads_folder_only_serves_images(): void
    {
        $htaccess = (string) File::get(public_path('uploads/.htaccess'));

        $this->assertStringContainsString('Require all denied', $htaccess);
        $this->assertStringContainsString('jpe?g|png|gif|webp', $htaccess);
        $this->assertStringContainsString('nosniff', $htaccess);
    }
}

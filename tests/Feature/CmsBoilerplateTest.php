<?php

namespace Tests\Feature;

use App\Models\ContentBlock;
use App\Models\Media;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use App\Support\Cms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class CmsBoilerplateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cms::flushMemoryCache();
        $this->seed();
    }

    public function test_public_frontend_renders_clean_html_without_inline_editor_for_guests(): void
    {
        $response = $this->get('/');
        $response->assertOk();
        $response->assertSee('Nusa Digital Studio');
        $response->assertDontSee('data-cms=');
        $response->assertDontSee('cms-inline-bar');

        $this->get('/news')->assertOk()->assertSee('Welcome to Our New Website');
        $this->get('/news/welcome-to-our-new-website')->assertOk();
        $this->get('/news/upcoming-promotion-announcement-draft')->assertNotFound();
        $this->get('/about-us')->assertOk()->assertSee('About Us');
        $this->get('/services')->assertOk()->assertSee('Services');
    }

    public function test_role_based_access_control_separates_super_admin_and_editor(): void
    {
        $this->get('/admin')->assertRedirect('/login');

        $editor = User::where('email', 'client@example.com')->firstOrFail();
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        // Editor can access content management & safe settings
        $this->actingAs($editor)->get('/admin')->assertOk();
        $this->actingAs($editor)->get('/admin/posts')->assertOk();
        $this->actingAs($editor)->get('/admin/pages')->assertOk();
        $this->actingAs($editor)->get('/admin/media')->assertOk();
        $this->actingAs($editor)->get('/admin/settings')->assertOk();

        // Editor is blocked from developer/super-admin areas
        $this->actingAs($editor)->get('/admin/users')->assertForbidden();
        $this->actingAs($editor)->get('/admin/blocks')->assertForbidden();
        $this->actingAs($editor)->get('/admin/system')->assertForbidden();

        // Super Admin can access developer/system tools
        $this->actingAs($admin)->get('/admin/users')->assertOk();
        $this->actingAs($admin)->get('/admin/blocks')->assertOk();
        $this->actingAs($admin)->get('/admin/system')->assertOk();
    }

    public function test_inactive_user_cannot_sign_in(): void
    {
        $editor = User::where('email', 'client@example.com')->firstOrFail();
        $editor->update(['is_active' => false]);

        $response = $this->post('/login', [
            'email' => 'client@example.com',
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_text_saved_with_the_old_click_to_edit_still_shows_cleaned(): void
    {
        $editor = User::where('email', 'client@example.com')->firstOrFail();

        // Logged-in user sees floating Visual Page Builder bar (not legacy Edit Mode ON/OFF)
        $front = $this->actingAs($editor)->get('/');
        $front->assertOk();
        $front->assertSee('data-cms-builder-bar', false);
        $front->assertSee('Visual Page Builder');
        $front->assertDontSee('cms-inline-bar');

        // Text saved with the old click-to-edit feature still shows, cleaned
        ContentBlock::create([
            'key' => 'home.hero_title', 'type' => ContentBlock::TYPE_TEXT, 'page_group' => 'home',
            'content' => 'Custom Headline Updated Inline',
        ]);
        $clean = ContentBlock::sanitizeContent(ContentBlock::TYPE_RICHTEXT, '<p>Clean <strong>bold</strong> text.</p><script>alert(1)</script>');
        $this->assertStringNotContainsString('<script>', $clean);
        $this->assertStringContainsString('<strong>bold</strong>', $clean);

        // Public visitor now sees updated headline cleanly
        Cms::flushMemoryCache();
        $this->get('/')->assertSee('Custom Headline Updated Inline');
    }

    public function test_posts_and_custom_pages_crud_and_reserved_slug_guard(): void
    {
        $editor = User::where('email', 'client@example.com')->firstOrFail();

        // Create & publish a post
        $this->actingAs($editor)->post('/admin/posts', [
            'title' => 'New Branch Opening in Penang',
            'excerpt' => 'Visit our newest office.',
            'body' => '<p>Grand opening details.</p>',
            'status' => Post::STATUS_PUBLISHED,
            'meta_title' => 'Penang Opening',
            'meta_description' => 'SEO description for Penang opening.',
        ])->assertRedirect();

        $post = Post::where('slug', 'new-branch-opening-in-penang')->firstOrFail();
        $this->get('/news/'.$post->slug)
            ->assertOk()
            ->assertSee('New Branch Opening in Penang')
            ->assertSee('SEO description for Penang opening.');

        // Reserved slug on Custom Page must be rejected
        $this->actingAs($editor)->post('/admin/pages', [
            'title' => 'Admin Hijack',
            'slug' => 'admin',
            'body' => '<p>Should fail</p>',
            'status' => Page::STATUS_PUBLISHED,
        ])->assertSessionHasErrors('slug');

        // Valid Custom Page works and appears in nav
        $this->actingAs($editor)->post('/admin/pages', [
            'title' => 'Privacy Policy',
            'slug' => 'privacy-policy',
            'body' => '<p>We respect your privacy.</p>',
            'status' => Page::STATUS_PUBLISHED,
            'show_in_nav' => '1',
            'nav_order' => 5,
        ])->assertRedirect();

        $this->get('/privacy-policy')->assertOk()->assertSee('We respect your privacy.');
        $this->get('/')->assertSee('Privacy Policy');
    }

    public function test_media_upload_stores_directly_in_public_uploads_without_symlinks(): void
    {
        $editor = User::where('email', 'client@example.com')->firstOrFail();
        $file = UploadedFile::fake()->image('banner.png', 400, 200);

        $this->actingAs($editor)->post(route('admin.media.store'), ['files' => [$file]])->assertRedirect();

        $media = Media::latest('id')->firstOrFail();
        $fullPath = public_path($media->path);

        $this->assertTrue(str_starts_with($media->path, 'uploads/'));
        $this->assertTrue(File::isFile($fullPath));
        $this->assertSame(400, $media->width);
        $this->assertSame(200, $media->height);

        // Clean up uploaded test file via delete endpoint
        $this->actingAs($editor)->delete(route('admin.media.destroy', $media))->assertRedirect();
        $this->assertFalse(File::isFile($fullPath));
    }

    public function test_super_admin_cpanel_utilities_and_localization_switch(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        // One-click Clear Cache
        $this->actingAs($admin)->post('/admin/system/clear-cache')
            ->assertRedirect(route('admin.system.index'));

        // Switch Admin locale to Bahasa Melayu via Site Settings
        $this->actingAs($admin)->put('/admin/settings', [
            'site_title' => 'Syarikat Demo',
            'active_theme' => 'starter',
            'site_locale' => 'ms',
        ])->assertRedirect(route('admin.settings.edit'));

        Cms::flushMemoryCache();
        $this->assertSame('ms', Cms::setting('site_locale'));

        // Test cPanel ZIP packager command
        $zipPath = storage_path('app/test-cpanel-package.zip');
        @unlink($zipPath);

        // Left behind on the computer that builds the ZIP.
        $private = ['auth.json', 'zip-test.pem', 'zip-test.key', 'zip-test.sql', 'database/zip-test.sqlite', 'database/zip-test.sqlite-wal', 'public/uploads/zip-test.jpg'];
        $mine = array_filter($private, fn (string $file) => ! file_exists(base_path($file)));
        array_map(fn (string $file) => file_put_contents(base_path($file), 'x'), $mine);
        try {
            $this->artisan('cms:package-cpanel', ['--output' => $zipPath])
                ->assertSuccessful();
        } finally {
            array_map(fn (string $file) => unlink(base_path($file)), $mine);
        }

        $this->assertFileExists($zipPath);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath) === true);
        $this->assertNotFalse($zip->locateName('.htaccess'));
        $this->assertNotFalse($zip->locateName('themes/starter/theme.json'));
        $this->assertFalse($zip->locateName('tests/Feature/CmsBoilerplateTest.php'));
        foreach ($private as $file) {
            $this->assertFalse($zip->locateName($file), $file);
        }
        foreach (['resources/update-key.pem', 'public/uploads/.htaccess', 'vendor/autoload.php', '.env'] as $file) {
            $this->assertNotFalse($zip->locateName($file), $file);
        }
        $zip->close();

        @unlink($zipPath);
    }
}

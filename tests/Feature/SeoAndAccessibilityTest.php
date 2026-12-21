<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use App\Support\Cms;
use App\Support\MediaUploader;
use App\Support\SiteMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SeoAndAccessibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
        Media::flushAltCache();
    }

    public function test_posts_carry_share_tags_and_article_json_ld(): void
    {
        // A missing upload is left out of the page, so the cover has to exist
        $cover = public_path('uploads/2026/12/cover.jpg');
        if (! is_file($cover)) {
            File::ensureDirectoryExists(dirname($cover));
            File::put($cover, 'jpg');
            $this->beforeApplicationDestroyed(fn () => File::delete($cover));
        }
        $post = Post::query()->published()->firstOrFail();
        $post->forceFill(['featured_image' => '/uploads/2026/12/cover.jpg', 'title' => 'Kopi </script><script>alert(1)</script>'])->save();

        $html = $this->get($post->publicUrl())->assertOk()->getContent();

        $this->assertStringContainsString('<meta property="og:type" content="article">', $html);
        $this->assertStringContainsString('<meta property="og:url" content="'.e($post->publicUrl()).'">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="'.e(url('/uploads/2026/12/cover.jpg')).'">', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);

        $this->assertSame(1, preg_match('#<script type="application/ld\+json" nonce="[^"]+">(.*?)</script>#s', $html, $m));
        $data = json_decode($m[1], true);
        $this->assertSame('Article', $data['@type']);
        $this->assertSame($post->title, $data['headline']);
        $this->assertSame([url('/uploads/2026/12/cover.jpg')], $data['image']);
        $this->assertStringNotContainsString('</script><script>', $m[1]);
    }

    public function test_drafts_and_regular_pages_get_no_article_data(): void
    {
        $home = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('<meta property="og:type" content="website">', $home);
        $this->assertStringNotContainsString('application/ld+json', $home);
        $this->assertSame(1, substr_count($home, 'rel="canonical"'));
    }

    public function test_uploads_no_longer_use_the_file_name_as_alt_text(): void
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $media = MediaUploader::uploadImage(UploadedFile::fake()->image('IMG_2034.jpg', 20, 20), $user->id);

        try {
            $this->assertNull($media->alt_text);
            $this->assertFalse($media->hasRealAltText());

            $this->actingAs($user)->get(route('admin.media.index'))->assertOk()->assertSee(__('cms.media.alt_missing'));
        } finally {
            File::delete(public_path($media->path));
        }
    }

    public function test_section_images_use_media_library_alt_text(): void
    {
        SiteMode::apply(SiteMode::MODE_BUSINESS);
        Media::create(['filename' => 'team.jpg', 'original_name' => 'team.jpg', 'path' => 'uploads/2026/12/team.jpg', 'mime_type' => 'image/jpeg', 'alt_text' => 'Our five staff outside the Shah Alam shop']);
        Media::create(['filename' => 'dsc.jpg', 'original_name' => 'DSC0001.jpg', 'path' => 'uploads/2026/12/dsc.jpg', 'mime_type' => 'image/jpeg', 'alt_text' => 'DSC0001']);

        Page::query()->where('is_home', true)->update(['is_home' => false]);
        Page::query()->create([
            'title' => 'Home', 'slug' => 'home-alt', 'is_home' => true, 'status' => 'published',
            'sections_json' => json_encode([
                ['id' => 'h1', 'type' => 'hero', 'data' => ['title' => 'Welcome', 'image' => '/uploads/2026/12/team.jpg', 'layout' => 'split']],
                ['id' => 'i1', 'type' => 'image', 'data' => ['image' => '/uploads/2026/12/dsc.jpg', 'caption' => '']],
            ]),
        ]);
        Cms::flushMemoryCache();

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('alt="Our five staff outside the Shah Alam shop"', $html);
        $this->assertStringNotContainsString('alt="DSC0001"', $html);
        $this->assertStringNotContainsString('alt="Image"', $html);
    }

    public function test_cart_drawer_close_button_has_a_label(): void
    {
        SiteMode::apply(SiteMode::MODE_ECOMMERCE);
        Cms::flushMemoryCache();

        $this->get('/')->assertOk()->assertSee('data-mc-close-cart aria-label="Close"', false);
    }
}

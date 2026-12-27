<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use App\Support\Cms;
use App\Support\HtmlSanitizer;
use App\Support\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhaseOneUxEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = User::ROLE_SUPER_ADMIN): User
    {
        return User::create([
            'name' => $role === User::ROLE_SUPER_ADMIN ? 'Super Admin' : 'Client Editor',
            'email' => $role.'-'.uniqid().'@example.com',
            'password' => Hash::make('Secret123!'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_super_admin_can_customize_blog_label_and_slug_while_editor_is_forbidden(): void
    {
        $superAdmin = $this->makeUser(User::ROLE_SUPER_ADMIN);
        $editor = $this->makeUser(User::ROLE_EDITOR);

        // Client/Editor must be blocked (403)
        $this->actingAs($editor)
            ->put(route('admin.posts.blog-settings'), [
                'blog_label' => 'Journal',
                'blog_slug' => 'journal',
            ])
            ->assertForbidden();

        // Reserved slug is rejected
        $this->actingAs($superAdmin)
            ->put(route('admin.posts.blog-settings'), [
                'blog_label' => 'Admin Blog',
                'blog_slug' => 'admin',
            ])
            ->assertSessionHasErrors('blog_slug');

        // Valid custom label & slug succeeds
        $this->actingAs($superAdmin)
            ->put(route('admin.posts.blog-settings'), [
                'blog_label' => 'Blog',
                'blog_slug' => 'blog',
            ])
            ->assertRedirect(route('admin.posts.index'))
            ->assertSessionHas('success');

        $this->assertSame('Blog', Cms::blogLabel());
        $this->assertSame('blog', Cms::blogSlug());

        $post = Post::create([
            'title' => 'First Custom Blog Post',
            'slug' => 'first-custom-blog-post',
            'body' => '<p>Hello custom blog!</p>',
            'status' => Post::STATUS_PUBLISHED,
            'published_at' => now()->subMinute(),
            'author_id' => $superAdmin->id,
        ]);

        // Public index & single post resolve on the new custom /blog slug
        $this->get('/blog')
            ->assertOk()
            ->assertSee('First Custom Blog Post')
            ->assertSee('<h1 class="page-banner-title">Blog</h1>', false);

        $this->get('/blog/first-custom-blog-post')
            ->assertOk()
            ->assertSee('Hello custom blog!');

        $this->assertStringEndsWith('/blog/first-custom-blog-post', $post->publicUrl());
    }

    public function test_website_header_menu_controls_toggle_pages_blog_and_whatsapp(): void
    {
        $editor = $this->makeUser(User::ROLE_EDITOR);
        Cms::setSetting('whatsapp', '60123456789', 'general');
        Cms::flushMemoryCache();

        $page = Page::create([
            'title' => 'Services',
            'slug' => 'services',
            'body' => '<p>Our services</p>',
            'status' => Page::STATUS_PUBLISHED,
            'show_in_nav' => true,
            'nav_order' => 1,
            'author_id' => $editor->id,
        ]);

        // Initially visible in header nav
        $this->get('/')
            ->assertOk()
            ->assertSee('Services')
            ->assertSee('wa.me/60123456789');

        // 1-click toggle hides the page from website menu
        $this->actingAs($editor)
            ->patch(route('admin.pages.toggle-nav', $page))
            ->assertRedirect();

        $this->assertFalse($page->fresh()->show_in_nav);

        // Hide Blog link and WhatsApp CTA from header menu
        $this->actingAs($editor)
            ->put(route('admin.pages.menu-settings'), [
                'menu_show_blog' => '0',
                'menu_show_whatsapp' => '0',
            ])
            ->assertRedirect();

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('href="'.route('pages.show', 'services').'"', $html);
        $this->assertFalse(Cms::menuShowsBlog());
        $this->assertFalse(Cms::menuShowsWhatsapp());
    }

    public function test_wysiwyg_html_sanitizer_preserves_rich_formatting_and_strips_xss(): void
    {
        $dirty = '<h2 style="text-align: center; color: #1d4ed8;">Title</h2>'
            .'<p><mark style="background-color: #fef08a;">Highlight</mark> and <del>old</del> <code>code</code></p>'
            .'<table><thead><tr><th>Plan</th><th>Price</th></tr></thead><tbody><tr><td>Basic</td><td>RM 99</td></tr></tbody></table>'
            .'<hr><script>alert(1)</script><p onclick="evil()" style="background:url(javascript:alert(1));color:#dc2626;">Safe text</p>'
            .'<a href="javascript:alert(1)">Bad</a>';

        $clean = HtmlSanitizer::sanitize($dirty);

        $this->assertStringContainsString('<table>', $clean);
        $this->assertStringContainsString('<th>Plan</th>', $clean);
        $this->assertStringContainsString('<mark', $clean);
        $this->assertStringContainsString('<del>old</del>', $clean);
        $this->assertStringContainsString('<hr>', $clean);
        $this->assertStringContainsString('text-align: center', $clean);
        $this->assertStringContainsString('color: #1d4ed8', $clean);
        $this->assertStringContainsString('background-color: #fef08a', $clean);
        $this->assertStringContainsString('color: #dc2626', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
    }

    public function test_complete_footer_customizer_saves_and_renders_on_public_website(): void
    {
        $editor = $this->makeUser(User::ROLE_EDITOR);
        Cms::setSetting('social_links', json_encode([
            ['label' => 'Instagram', 'url' => 'https://instagram.com/mudahcms'],
            ['label' => 'TikTok', 'url' => 'https://tiktok.com/@mudahcms'],
        ]), 'general');
        Cms::flushMemoryCache();

        $this->actingAs($editor)
            ->put(route('admin.design.update'), [
                'typo_layout_present' => '1',
                'footer_config_present' => '1',
                'footer_logo_mode' => 'custom',
                'footer_logo_url' => '/uploads/mini-logo.png',
                'footer_logo_height' => 40,
                'footer_description' => 'Handcrafted in Malaysia for modern businesses.',
                'footer_copyright' => 'Syarikat Contoh Sdn Bhd',
                'footer_bg_color' => '#1e1b4b',
                'footer_text_color' => '#e0e7ff',
                'footer_size' => 'spacious',
                'footer_align' => 'center',
                'footer_show_auto_nav' => '1',
                'footer_show_contact' => '0',
                'footer_show_socials' => '1',
                'footer_link_labels' => ['Privacy Policy', 'Terms of Service'],
                'footer_link_urls' => ['/privacy', 'https://example.com/terms'],
                'footer_link_new_tabs' => [1 => '1'],
            ])
            ->assertRedirect(route('admin.design.customize'))
            ->assertSessionHas('success');

        $cfg = ThemeManager::getFooterConfig();
        $this->assertSame('#1e1b4b', $cfg['bg_color']);
        $this->assertSame('spacious', $cfg['size']);
        $this->assertSame('center', $cfg['align']);
        $this->assertCount(2, $cfg['links']);
        $this->assertFalse($cfg['links'][0]['new_tab']);
        $this->assertTrue($cfg['links'][1]['new_tab']);

        $this->get('/')
            ->assertOk()
            ->assertSee('footer-size-spacious')
            ->assertSee('footer-align-center')
            ->assertSee('--footer-bg: #1e1b4b;', false)
            ->assertSee('--footer-text: #e0e7ff;', false)
            ->assertSee('--footer-logo-h: 40px;', false)
            ->assertSee('style="height:40px;max-height:40px;width:auto;"', false)
            ->assertSee('.site-footer .footer-mini-logo', false)
            ->assertSee('mini-logo.png')
            ->assertSee('Handcrafted in Malaysia for modern businesses.')
            ->assertSee('Syarikat Contoh Sdn Bhd')
            ->assertSee('Privacy Policy')
            ->assertSee('Terms of Service')
            ->assertSee('class="cms-ico"', false);

        // Reset to Theme Defaults must succeed cleanly without undefined method error
        $this->actingAs($editor)
            ->post(route('admin.design.reset'))
            ->assertRedirect(route('admin.design.customize'))
            ->assertSessionHas('success');
    }

    public function test_cms_guide_page_renders_role_appropriate_chapters(): void
    {
        $superAdmin = $this->makeUser(User::ROLE_SUPER_ADMIN);
        $editor = $this->makeUser(User::ROLE_EDITOR);

        // Super Admin sees all 11 chapters including SMTP & Backup, with formatted bold/italic/code and zero raw translation keys
        $this->actingAs($superAdmin)
            ->get(route('admin.guide.index'))
            ->assertOk()
            ->assertSee('guide-ch-1')
            ->assertSee('guide-ch-6')
            ->assertSee('guide-ch-7')
            ->assertSee('AI Studio (Zero-PHP Themes &amp; Zero-JS Add-ons)', false)
            ->assertSee('guide-ch-8')
            ->assertSee('guide-ch-11')
            ->assertSee('https://github.com/dhiyafaris/MudahCMS/wiki/Backups-and-Restore')
            ->assertSee('Notifications (Email &amp; Telegram Bot)', false)
            ->assertSee('<strong>Visual Page Builder</strong>', false)
            ->assertSee('<em>', false)
            ->assertSee('<code class="guide-code">', false)
            ->assertDontSee('cms.settings.')
            ->assertDontSee('cms.guide.')
            ->assertDontSee('cms.notifications.');

        // Client/Editor sees Chapters 1-6 only (Super Admin chapters hidden)
        $this->actingAs($editor)
            ->get(route('admin.guide.index'))
            ->assertOk()
            ->assertSee('guide-ch-1')
            ->assertSee('guide-ch-6')
            ->assertDontSee('guide-ch-7')
            ->assertDontSee('guide-ch-10')
            ->assertDontSee('/wiki')
            ->assertSee('Mudah CMS');

        // Super Admin can configure custom White-Label Client Panel Brand Name
        $this->actingAs($superAdmin)
            ->put(route('admin.settings.update'), [
                'site_title' => 'Klien Demo',
                'active_theme' => 'starter',
                'site_locale' => 'en',
                'client_brand_name' => 'DhiyaFaris Agency Portal',
            ])
            ->assertRedirect(route('admin.settings.edit'));

        // Client sees custom White-Label brand name (never "Mudah CMS")
        $this->actingAs($editor)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('DhiyaFaris Agency Portal')
            ->assertDontSee('Mudah CMS');

        $this->actingAs($editor)
            ->get(route('admin.guide.index'))
            ->assertOk()
            ->assertSee('DhiyaFaris Agency Portal')
            ->assertDontSee('Mudah CMS');

        // Super Admin still sees "Mudah CMS"
        $this->actingAs($superAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Mudah CMS');

        // Client/Editor cannot overwrite client_brand_name
        $this->actingAs($editor)
            ->put(route('admin.settings.update'), [
                'site_title' => 'Klien Demo',
                'client_brand_name' => 'Unauthorized Override',
            ])
            ->assertRedirect(route('admin.settings.edit'));

        $this->assertSame('DhiyaFaris Agency Portal', Cms::clientBrandName());
    }
}

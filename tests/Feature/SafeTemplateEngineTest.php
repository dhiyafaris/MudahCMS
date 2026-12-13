<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Support\Cms;
use App\Support\HtmlSanitizer;
use App\Support\SafeTemplateEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SafeTemplateEngineTest extends TestCase
{
    use RefreshDatabase;

    private const XSS_PAYLOAD = '<img alt="{{"><span>}}</span><img alt=" src=x onerror=alert(1) ">';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
    }

    public function test_substituted_values_are_never_evaluated_as_template_code(): void
    {
        $engine = new SafeTemplateEngine;

        $this->assertSame(
            '<div>{{ secret }}</div>',
            $engine->render('<div>{{{ body }}}</div>', ['body' => '{{ secret }}', 'secret' => 'LEAKED'])
        );

        $this->assertSame(
            '<p>{{{ secret }}}</p>',
            $engine->render('<p>{{{ body }}}</p>', ['body' => '{{{ secret }}}', 'secret' => 'LEAKED'])
        );

        // Escaped output stays escaped and raw output stays raw in one pass.
        $this->assertSame(
            '&lt;b&gt;x&lt;/b&gt; <b>x</b>',
            $engine->render('{{ v }} {{{ v }}}', ['v' => '<b>x</b>'])
        );
    }

    public function test_sanitized_post_body_cannot_break_out_into_script_on_public_page(): void
    {
        $author = User::where('email', 'admin@example.com')->firstOrFail();
        $cleanBody = HtmlSanitizer::sanitize(self::XSS_PAYLOAD);

        $post = Post::create([
            'title' => 'Template Injection Regression',
            'slug' => 'template-injection-regression',
            'body' => $cleanBody,
            'status' => Post::STATUS_PUBLISHED,
            'published_at' => now()->subMinute(),
            'author_id' => $author->id,
        ]);

        $this->get($post->publicUrl())
            ->assertOk()
            ->assertSee($cleanBody, false)
            ->assertDontSee('<img alt="</span><img alt=" src=x onerror=', false);
    }

    public function test_post_body_cannot_read_private_settings_through_template_helpers(): void
    {
        Cms::setSetting('security_admin_path', 'hidden-panel-xyz', 'security');
        Cms::flushMemoryCache();
        $author = User::where('email', 'admin@example.com')->firstOrFail();

        $post = Post::create([
            'title' => 'Setting Leak Regression',
            'slug' => 'setting-leak-regression',
            'body' => HtmlSanitizer::sanitize('<p>{{ cms.setting("security_admin_path") }}</p>'),
            'status' => Post::STATUS_PUBLISHED,
            'published_at' => now()->subMinute(),
            'author_id' => $author->id,
        ]);

        $this->get($post->publicUrl())
            ->assertOk()
            ->assertDontSee('hidden-panel-xyz');
    }

    public function test_cms_setting_helper_only_exposes_public_keys(): void
    {
        Cms::setSetting('site_title', 'Kedai Kopi Faris', 'general');
        Cms::setSetting('security_admin_path', 'hidden-panel-xyz', 'security');
        Cms::flushMemoryCache();
        $engine = new SafeTemplateEngine;

        $this->assertSame('Kedai Kopi Faris', $engine->render("{{ cms.setting('site_title') }}"));
        $this->assertSame('', $engine->render("{{ cms.setting('security_admin_path') }}"));
        $this->assertSame('fallback', $engine->render("{{ cms.setting('security_admin_path', 'fallback') }}"));
    }
}

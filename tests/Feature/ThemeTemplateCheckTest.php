<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Cms;
use App\Support\ThemeManager;
use App\Support\ThemeTemplateCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ThemeTemplateCheckTest extends TestCase
{
    use RefreshDatabase;

    private const THEME = 'check-test-theme';

    // The mistakes a real AI-made theme shipped with: homepage list on the blog page, and
    // slot.content / bare fields instead of post.body / page.body.
    private const BROKEN = [
        'templates/posts-index.html' => '{{#each other_blog_posts}}<a href="{{ url }}">{{ title }}</a>{{else}}<p>None</p>{{/each}}',
        'templates/post-show.html' => '<h1>{{ meta_title }}</h1><p>{{ published_date }}</p>{{{ slot.content }}}',
        'templates/page-show.html' => '<h1>{{ meta_title }}</h1>{{{ slot.content }}}',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Cms::flushMemoryCache();
        $this->seed();
        File::deleteDirectory(ThemeManager::themesPath().'/'.self::THEME);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(ThemeManager::themesPath().'/'.self::THEME);
        File::deleteDirectory(public_path('theme-assets/'.self::THEME));
        parent::tearDown();
    }

    private function makeBrokenTheme(): void
    {
        $dir = ThemeManager::themesPath().'/'.self::THEME;
        File::copyDirectory(ThemeManager::themesPath().'/starter', $dir);
        foreach (self::BROKEN as $file => $content) {
            File::put($dir.'/'.$file, $content);
        }
    }

    public function test_the_starter_theme_has_no_warnings(): void
    {
        $this->assertSame([], ThemeTemplateCheck::forTheme('starter'));
    }

    public function test_each_kind_of_empty_part_is_found(): void
    {
        $index = implode("\n", ThemeTemplateCheck::forFile('templates/posts-index.html', self::BROKEN['templates/posts-index.html']));
        $this->assertStringContainsString('"other_blog_posts", which only exists on the homepage', $index);
        $this->assertStringContainsString('never shows {{#each posts}}', $index);

        $post = implode("\n", ThemeTemplateCheck::forFile('templates/post-show.html', self::BROKEN['templates/post-show.html']));
        $this->assertStringContainsString('slot.*', $post);
        $this->assertStringContainsString('never shows {{{ post.body }}}', $post);
        $this->assertStringContainsString('Use "post.published_date"', $post);

        $page = implode("\n", ThemeTemplateCheck::forFile('templates/page-show.html', self::BROKEN['templates/page-show.html']));
        $this->assertStringContainsString('never shows {{{ page.body }}}', $page);

        // Fields inside a loop belong to the loop's items, and other files aren't page templates.
        $this->assertSame([], ThemeTemplateCheck::forFile('templates/post-show.html', '{{{ post.body }}}{{#each related_posts}}{{ title }}{{/each}}'));
        $this->assertSame([], ThemeTemplateCheck::forFile('templates/layout.html', '{{{ slot.head }}}{{{ slot.content }}}{{{ slot.body_end }}}'));
        // A layout that leaves out a slot, or prints it as text with two braces, is reported.
        $this->assertCount(2, ThemeTemplateCheck::forFile('templates/layout.html', '{{ slot.head }}{{{ slot.content }}}'));
        $this->assertSame([], ThemeTemplateCheck::forTheme('starter'));
        $this->assertSame([], ThemeTemplateCheck::forFile('assets/css/style.css', '.a{}'));
    }

    public function test_warnings_show_on_the_themes_page_and_in_the_editor(): void
    {
        $this->makeBrokenTheme();
        $admin = User::where('role', User::ROLE_SUPER_ADMIN)->firstOrFail();

        $this->actingAs($admin)->get(route('admin.themes.index'))
            ->assertOk()
            ->assertSee(__('cms.studio.check_badge'))
            ->assertSee('other_blog_posts');

        $this->actingAs($admin)->get(route('admin.themes.editor', ['slug' => self::THEME, 'file' => 'templates/page-show.html']))
            ->assertOk()
            ->assertSee(__('cms.studio.check_intro'))
            ->assertSee('{{{ page.body }}}');

        $this->actingAs($admin)->get(route('admin.themes.editor', ['slug' => 'starter', 'file' => 'templates/page-show.html']))
            ->assertOk()
            ->assertDontSee(__('cms.studio.check_intro'));
    }

    public function test_ai_bundles_report_their_warnings(): void
    {
        $files = [
            'theme.json' => File::get(ThemeManager::themesPath().'/starter/theme.json'),
            'templates/layout.html' => '<!DOCTYPE html><html><head><link rel="stylesheet" href="{{ theme_asset(\'css/style.css\') }}">{{{ slot.head }}}</head>'
                .'<body>{{{ slot.body_start }}}<main>{{{ slot.content }}}</main>{{{ slot.footer_top }}}{{{ slot.body_end }}}</body></html>',
            'templates/home.html' => '<h1>{{ site.title }}</h1>',
            'assets/css/style.css' => 'body{margin:0}',
        ];

        $applied = ThemeManager::applyBundle(self::THEME, self::BROKEN + $files);

        $this->assertTrue($applied['ok'], implode(' | ', $applied['errors']));
        $this->assertNotEmpty($applied['warnings']);
        $this->assertStringContainsString('other_blog_posts', implode("\n", $applied['warnings']));
    }
}

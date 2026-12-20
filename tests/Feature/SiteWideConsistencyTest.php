<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Page;
use App\Models\User;
use App\Support\AddonManager;
use App\Support\Cms;
use App\Support\PageBuilder\SectionCatalog;
use App\Support\Payments\PaymentManager;
use App\Support\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Site-wide rules: times follow the site's time zone, switched-off modules leak nothing,
 * the Client Structure Lock covers the Pages screen, links work in a subfolder install,
 * and visitors see the site's language.
 */
class SiteWideConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->client = User::where('email', 'client@example.com')->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function setting(string $key, string $value, string $group = 'general'): void
    {
        Cms::setSetting($key, $value, $group);
        Cms::flushMemoryCache();
    }

    private function inSubfolder(string $path = '/web/'): void
    {
        $this->app->instance('request', Request::create('https://example.com'.$path, 'GET', [], [], [], [
            'SCRIPT_NAME' => '/web/index.php',
            'PHP_SELF' => '/web/index.php',
            'SCRIPT_FILENAME' => public_path('index.php'),
            'REQUEST_URI' => $path,
        ]));
    }

    public function test_dates_follow_the_site_time_zone(): void
    {
        $this->setting('site_timezone', 'Asia/Kuala_Lumpur');
        // 20:30 UTC on the 19th is already 04:30 on the 20th in Kuala Lumpur.
        Carbon::setTestNow(Carbon::parse('2026-12-19 20:30:00', 'UTC'));

        $this->assertSame('2026-12-20 04:30', Cms::localNow()->format('Y-m-d H:i'));
        $this->assertSame('04:30', Cms::localTimestamp(now()->getTimestamp())->format('H:i'));
        $this->assertStringStartsWith('ORD-20261220-', Order::generateOrderNumber());
    }

    public function test_a_switched_off_shop_shows_no_payment_details(): void
    {
        $this->setting('shop_enable_duitnow', '1', 'shop');
        $this->setting('shop_bank_account', '1234567890', 'shop');
        $this->setting('module_shop', '0', 'modules');

        $this->assertSame([], PaymentManager::availableMethods());
        $this->get('/')->assertOk()->assertDontSee('1234567890');
    }

    public function test_a_switched_off_blog_gives_themes_no_news_link(): void
    {
        $this->setting('module_blog', '0', 'modules');
        $context = (new \ReflectionMethod(ThemeManager::class, 'buildSiteContext'))->invoke(null, 'starter');
        $this->assertSame('', $context['routes']['news']);
    }

    public function test_the_structure_lock_covers_the_pages_screen(): void
    {
        $this->setting('lock_section_structure', '1', 'security');
        $page = Page::create(['title' => 'About', 'slug' => 'about-x', 'body' => '', 'status' => Page::STATUS_PUBLISHED, 'show_in_nav' => true, 'nav_order' => 3]);

        $this->actingAs($this->client)->get(route('admin.pages.create'))->assertForbidden();
        $this->actingAs($this->client)->post(route('admin.pages.store'), ['title' => 'New', 'status' => 'published'])->assertForbidden();
        $this->actingAs($this->client)->delete(route('admin.pages.destroy', $page))->assertForbidden();
        $this->actingAs($this->client)->patch(route('admin.pages.toggle-nav', $page))->assertForbidden();
        $this->actingAs($this->client)->put(route('admin.pages.menu-settings'), ['menu_show_blog' => '1'])->assertForbidden();

        // Words still change; the address and menu place stay.
        $this->actingAs($this->client)->put(route('admin.pages.update', $page), [
            'title' => 'About Us', 'slug' => 'new-address', 'status' => 'published', 'show_in_nav' => '0', 'nav_order' => 9,
        ])->assertRedirect();
        $page->refresh();
        $this->assertSame(['About Us', 'about-x', true, 3], [$page->title, $page->slug, (bool) $page->show_in_nav, (int) $page->nav_order]);

        $this->actingAs($this->client)->get(route('admin.pages.index'))->assertOk()
            ->assertDontSee(route('admin.pages.create'))
            ->assertSee(__('cms.pages.structure_locked'));

        // The Super Admin is never locked.
        $this->actingAs($this->admin)->get(route('admin.pages.create'))->assertOk();
    }

    public function test_the_lock_never_adds_layout_settings_a_section_did_not_have(): void
    {
        $existing = [SectionCatalog::make('hero', ['title' => 'Hi'])];
        unset($existing[0]['data']['anchor']);
        $incoming = $existing;
        $incoming[0]['data']['title'] = 'Hello';
        $incoming[0]['data']['anchor'] = 'promo';

        $merged = SectionCatalog::mergeContentOnly($existing, $incoming);

        $this->assertSame('Hello', $merged[0]['data']['title']);
        $this->assertArrayNotHasKey('anchor', $merged[0]['data']);
    }

    public function test_root_links_get_the_site_folder_in_a_subfolder_install(): void
    {
        $this->inSubfolder();

        $html = Cms::rebaseHtml('<a href="/contact">a</a><img src="/uploads/x.jpg"><a href="/web/blog">b</a>'
            .'<a href="/web">c</a><a href="//evil.example/x">d</a><a href="https://x.example/">e</a><a href="/p?a=1&amp;b=2">f</a>');

        $this->assertStringContainsString('href="/web/contact"', $html);
        $this->assertStringContainsString('src="/web/uploads/x.jpg"', $html);
        $this->assertStringContainsString('href="/web/blog"', $html);
        $this->assertStringContainsString('href="/web"', $html);
        $this->assertStringContainsString('href="//evil.example/x"', $html);
        $this->assertStringContainsString('href="https://x.example/"', $html);
        $this->assertStringContainsString('href="/web/p?a=1&amp;b=2"', $html);

        // "//host" is another site, never one of our files.
        $this->assertSame('', Cms::resolvePublicUrl('//evil.example/x.png'));
    }

    public function test_links_stay_right_when_index_php_or_public_is_in_the_address(): void
    {
        // Root install opened as /index.php: nothing to add.
        $this->app->instance('request', Request::create('https://example.com/index.php', 'GET', [], [], [], [
            'SCRIPT_NAME' => '/index.php', 'PHP_SELF' => '/index.php', 'SCRIPT_FILENAME' => public_path('index.php'), 'REQUEST_URI' => '/index.php',
        ]));
        $this->assertSame('<img src="/uploads/a.jpg">', Cms::rebaseHtml('<img src="/uploads/a.jpg">'));

        // Subfolder opened as /web/index.php: one folder, never two.
        $this->app->instance('request', Request::create('https://example.com/web/index.php', 'GET', [], [], [], [
            'SCRIPT_NAME' => '/web/index.php', 'PHP_SELF' => '/web/index.php', 'SCRIPT_FILENAME' => public_path('index.php'), 'REQUEST_URI' => '/web/index.php',
        ]));
        $this->assertSame('<a href="/web/contact">x</a><a href="/web/about">y</a>', Cms::rebaseHtml('<a href="/web/contact">x</a><a href="/about">y</a>'));

        // Opened under /web/public: a link to the bare folder is already right.
        $this->app->instance('request', Request::create('https://example.com/web/public/', 'GET', [], [], [], [
            'SCRIPT_NAME' => '/web/public/index.php', 'PHP_SELF' => '/web/public/index.php', 'SCRIPT_FILENAME' => public_path('index.php'), 'REQUEST_URI' => '/web/public/',
        ]));
        $this->assertSame('<a href="/web">h</a> <a data-href="/x">d</a>', Cms::rebaseHtml('<a href="/web">h</a> <a data-href="/x">d</a>'));
    }

    public function test_the_contact_form_card_keeps_dark_text_on_dark_themes(): void
    {
        // The card is always white; without its own text colour a dark theme makes it unreadable.
        $css = (string) file_get_contents(base_path('addons/contact-form/style.css'));
        $this->assertMatchesRegularExpression('/\.cms-addon-contact \{[^}]*background: #ffffff;[^}]*color: #0f172a;/s', $css);
        // Heading and labels have their own colour, strong enough to beat a theme's ".prose h2".
        $this->assertMatchesRegularExpression('/\.cms-addon-contact \.cms-addon-contact-heading \{[^}]*color: #0f172a;/s', $css);
        $this->assertMatchesRegularExpression('/\.cms-addon-contact \.cms-form-field label \{[^}]*color: #0f172a;/s', $css);
    }

    public function test_visitors_see_the_site_language(): void
    {
        app()->setLocale('ms');

        $errors = validator(['customer_name' => ''], ['customer_name' => 'required'])->errors();
        $this->assertSame('Medan nama wajib diisi.', $errors->first('customer_name'));
        $this->assertSame('20 Dis 2026', Carbon::parse('2026-12-20')->translatedFormat('d M Y'));

        // Shipped add-on text follows the language until the owner changes it.
        $this->assertSame('Hantar Mesej Kepada Kami', AddonManager::all()['contact-form']['config']['heading']);
        $this->assertSame('Nama Penuh', AddonManager::all()['contact-form']['form_schema']['fields']['name']['label']);
    }
}

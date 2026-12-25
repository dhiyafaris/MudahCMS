<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\AddonManager;
use App\Support\Cms;
use App\Support\ExtensionSecurityScanner;
use App\Support\SiteMode;
use App\Support\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuditSecurityFixesTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $cleanupDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanupDirs as $dir) {
            File::deleteDirectory($dir);
        }
        parent::tearDown();
    }

    public function test_zero_js_check_sees_through_comments_whitespace_and_frames(): void
    {
        $tricks = [
            '<{{! x }}script>alert(1)</script>',
            '<img src="x" o{{! x }}nerror="alert(1)">',
            '<a href="java{{! x }}script:alert(1)">x</a>',
            '<a href="java&#10;script:alert(1)">x</a>',
            '<a href="java&Tab;script:alert(1)">x</a>',
            "<a href=\"java\nscript:alert(1)\">x</a>",
            '<frameset><frame src="/x"></frameset>',
            '<{{! x }}iframe src="/x"></iframe>',
            '<{{ site.title }}script src="/cms-assets/sections.js"></script>',
            '{{ <script src="/x.js">{{#if site.title}}{{/if}}</script>',
            '{{ <{{#if site.title}}{{/if}}script src="/x.js"></script>',
            '{{{! x }}{ <{{#if site.title}}{{/if}}script src="/x.js"></script>',
            '{{ "<img onerror=x>" }}',
        ];
        foreach ($tricks as $html) {
            $this->assertNotSame([], ExtensionSecurityScanner::zeroJsErrors('t.html', $html), $html);
        }

        $this->assertSame([], ExtensionSecurityScanner::zeroJsErrors('t.html', '<a href="{{ url }}">{{ title }}</a>{{! note }}'));
        $this->assertSame([], ExtensionSecurityScanner::zeroJsErrors('t.html', '{{! no <script> here }}{{#if a}}{{{ a }}}{{else}}{{ b }}{{/if}}'));
    }

    public function test_an_odd_manifest_is_refused_and_cannot_take_the_site_down(): void
    {
        $this->seed();
        $dir = AddonManager::addonsPath().'/audit-odd';
        $this->cleanupDirs[] = $dir;
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $odd = [
            ['author' => ['name' => 'Sam']], ['description' => ['x']], ['settings' => 'text'],
            ['settings' => ['a' => ['label' => ['x']]]], ['form' => ['fields' => 'x']], ['form' => ['fields' => ['a' => ['type' => ['x']]]]],
        ];
        foreach ($odd as $extra) {
            $json = (string) json_encode($extra + ['name' => 'Odd', 'version' => '1.0.0', 'slots' => ['shortcode']]);
            $this->assertNotSame([], ExtensionSecurityScanner::validateSingleFile('addon', 'addon.json', $json), $json);

            // Already on disk, from FTP or an older version.
            File::ensureDirectoryExists($dir);
            File::put($dir.'/template.html', '<p>Hi</p>');
            File::put($dir.'/addon.json', $json);
            AddonManager::flushCache();
            $this->get('/')->assertOk();
            $this->actingAs($admin)->get('/admin/addons')->assertOk()->assertSee('audit-odd');
            $this->actingAs($admin)->get('/admin/addons/audit-odd/settings')->assertOk();
        }

        $theme = ['name' => 'Odd', 'version' => '1.0.0'];
        foreach ([['author' => ['x']], ['tokens' => 'x'], ['tokens' => ['a' => ['label' => ['x'], 'css_var' => '--a']]], ['presets' => [['name' => ['x'], 'tokens' => []]]]] as $extra) {
            $this->assertNotSame([], ExtensionSecurityScanner::validateSingleFile('theme', 'theme.json', (string) json_encode($theme + $extra)), (string) json_encode($extra));
        }
        foreach (['starter', 'editorial', 'storefront', 'showcase'] as $slug) {
            $this->assertTrue(ExtensionSecurityScanner::validateThemeDirectory(base_path('themes/'.$slug))['valid'], $slug);
        }
    }

    public function test_ai_bundle_cannot_place_pages_in_assets_and_pages_are_never_published(): void
    {
        $slug = 'audit-pages';
        $this->cleanupDirs[] = base_path('themes/'.$slug);
        $this->cleanupDirs[] = public_path('theme-assets/'.$slug);
        $layout = '<!DOCTYPE html><html><head>{{{ slot.head }}}</head><body>{{{ slot.content }}}{{{ slot.body_end }}}</body></html>';
        $files = [
            'theme.json' => json_encode(['name' => 'Audit', 'version' => '1.0.0']),
            'templates/layout.html' => $layout,
            'assets/css/style.css' => 'body{color:red}',
        ];

        $bad = ThemeManager::applyBundle($slug, $files + ['assets/css/p.html' => '<p>hi</p>']);
        $this->assertFalse($bad['ok']);
        $this->assertFalse(ThemeManager::applyBundle($slug, $files + ['templates/x.css' => 'a{}'])['ok']);

        $this->assertTrue(ThemeManager::applyBundle($slug, $files)['ok']);
        // A page put there by other means (a ZIP, a hand copy) is still never published.
        File::put(base_path('themes/'.$slug.'/assets/css/sneaky.html'), '<p>x</p>');
        File::put(public_path('theme-assets/'.$slug.'/css/old.html'), '<p>x</p>');
        ThemeManager::syncAssetsToPublic($slug);
        $this->assertFileExists(public_path('theme-assets/'.$slug.'/css/style.css'));
        $this->assertFileDoesNotExist(public_path('theme-assets/'.$slug.'/css/sneaky.html'));
        $this->assertFileDoesNotExist(public_path('theme-assets/'.$slug.'/css/old.html'));
    }

    public function test_unpaid_unconfirmed_orders_give_their_stock_back_after_the_hold_time(): void
    {
        $this->seed();
        SiteMode::apply(SiteMode::MODE_ECOMMERCE);
        Cms::setSetting('whatsapp', '60123456789', 'general');
        Cms::flushMemoryCache();
        $p = Product::create(['name' => 'Kek', 'slug' => 'kek', 'price_sen' => 1000, 'stock_status' => Product::STOCK_IN_STOCK, 'stock_qty' => 5, 'is_active' => true]);

        $order = fn () => $this->postJson('/cms-shop/checkout', [
            'customer_name' => 'A', 'customer_phone' => '0123', 'payment_method' => 'whatsapp',
            'items' => [['product_id' => $p->id, 'qty' => 2]],
        ]);
        $order()->assertOk();
        $order()->assertOk();
        $this->assertSame(1, $p->fresh()->stock_qty);
        [$stale, $kept] = Order::query()->orderBy('id')->get()->all();
        $stale->forceFill(['created_at' => now()->subHours(49)])->save();
        $kept->forceFill(['created_at' => now()->subHours(49), 'order_status' => Order::STATUS_CONFIRMED])->save();

        $this->assertSame(1, Order::releaseExpiredHolds());
        $this->assertSame(Order::STATUS_CANCELLED, $stale->fresh()->order_status);
        $this->assertSame(Order::STATUS_CONFIRMED, $kept->fresh()->order_status);
        $this->assertSame(3, $p->fresh()->stock_qty);
        $this->assertSame(0, Order::releaseExpiredHolds()); // only once

        Cms::setSetting('shop_hold_hours', '0', 'shop');
        Cms::flushMemoryCache();
        $order()->assertOk();
        Order::query()->latest('id')->first()->forceFill(['created_at' => now()->subYear()])->save();
        $this->assertSame(0, Order::releaseExpiredHolds());
    }

    public function test_checkout_is_limited_per_visitor(): void
    {
        $this->seed();
        $codes = [];
        for ($i = 0; $i < 6; $i++) {
            $codes[] = $this->postJson('/cms-shop/checkout', [])->status();
        }
        $this->assertSame(429, end($codes));
    }

    public function test_a_known_browser_can_sign_in_while_strangers_hold_the_account_lock(): void
    {
        $user = User::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => Hash::make('Correct-Horse-9'), 'role' => 'super_admin', 'is_active' => true]);
        $key = 'mudah-login-account:'.sha1('owner@example.com');
        for ($i = 0; $i < 12; $i++) {
            RateLimiter::hit($key, 900);
        }

        $this->post('/login', ['email' => 'owner@example.com', 'password' => 'Correct-Horse-9'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->withCookie('mudah_known_device', sha1('owner@example.com'))
            ->post('/login', ['email' => 'owner@example.com', 'password' => 'Correct-Horse-9'])
            ->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_successful_sign_in_remembers_the_browser(): void
    {
        User::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => Hash::make('Correct-Horse-9'), 'role' => 'super_admin', 'is_active' => true]);

        $this->post('/login', ['email' => 'owner@example.com', 'password' => 'Correct-Horse-9'])
            ->assertCookie('mudah_known_device', sha1('owner@example.com'));
    }

    public function test_admin_path_cannot_be_a_blocked_folder_or_the_blog(): void
    {
        $this->seed();
        $admin = User::where('role', 'super_admin')->firstOrFail();
        foreach (['config', 'routes', Cms::blogSlug()] as $path) {
            $this->actingAs($admin)->put(route('admin.settings.update'), [
                'site_title' => 'X',
                'active_theme' => 'starter',
                'site_locale' => 'en',
                'security_settings_present' => '1',
                'security_admin_path' => $path,
            ])->assertSessionHasErrors('security_admin_path');
        }
    }
}

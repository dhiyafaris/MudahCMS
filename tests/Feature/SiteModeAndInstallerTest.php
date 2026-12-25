<?php

namespace Tests\Feature;

use App\Models\BioLink;
use App\Models\GalleryItem;
use App\Models\Order;
use App\Models\Post;
use App\Models\Product;
use App\Models\Revision;
use App\Models\User;
use App\Support\AddonManager;
use App\Support\Cms;
use App\Support\ExtensionSecurityScanner;
use App\Support\SiteMode;
use App\Support\ThemeManager;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class SiteModeAndInstallerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cms::flushMemoryCache();
        AddonManager::flushCache();
    }

    public function test_all_six_builtin_themes_pass_zero_php_security_scanner(): void
    {
        foreach (SiteMode::all() as $mode => $def) {
            $themeDir = base_path('themes/'.$def['theme']);
            $scan = ExtensionSecurityScanner::validateThemeDirectory($themeDir);

            $this->assertTrue(
                $scan['valid'],
                "Theme [{$def['theme']}] for mode [{$mode}] failed scanner: ".implode('; ', $scan['errors'])
            );
            $this->assertNotEmpty($scan['manifest']['presets'] ?? [], "Theme [{$def['theme']}] should declare color presets.");
        }
    }

    public function test_first_run_web_setup_wizard_installs_chosen_mode_and_locks_itself(): void
    {
        // Fresh uninitialized database redirects to /install
        $this->get('/')->assertRedirect('/install');
        $this->get('/admin')->assertRedirect('/install');

        // Setup page renders all 6 website concepts
        $wizard = $this->get('/install?lang=ms');
        $wizard->assertOk();
        $wizard->assertSee('Landing Page');
        $wizard->assertSee('Link-in-Bio');
        $wizard->assertSee('E-Commerce Basic');

        // Complete setup choosing Landing Page concept
        $res = $this->post('/install', [
            'site_locale' => 'ms',
            'site_mode' => SiteMode::MODE_LANDING,
            'site_title' => 'Kempen Raya Kita',
            'site_tagline' => 'Promosi istimewa hujung minggu.',
            'whatsapp' => '60198887777',
            'email' => 'boss@kempen.test',
            'admin_name' => 'Faris Admin',
            'admin_email' => 'boss@kempen.test',
            'admin_password' => 'strongpass123',
            'admin_password_confirmation' => 'strongpass123',
            'site_url' => 'https://example.test',
            'load_demo' => '1',
        ]);

        $res->assertRedirect('/admin');
        $this->assertAuthenticated();

        Cms::flushMemoryCache();
        $this->assertSame(SiteMode::MODE_LANDING, SiteMode::current());
        $this->assertSame('starter', Cms::activeTheme());
        $this->assertTrue(SiteMode::isSetupCompleted());

        // Installer MUST be locked (404) after completion
        $this->get('/install')->assertNotFound();
        $this->post('/install', ['site_mode' => 'blog'])->assertNotFound();

        // Frontend renders All-in-One Visual Builder Landing blueprint cleanly
        $this->get('/')->assertOk()->assertSee('Kempen Raya Kita')->assertSee('Simple, Transparent Pricing');
    }

    public function test_setup_never_shows_the_login_email_to_visitors(): void
    {
        $this->get('/install')->assertOk()->assertSee(__('cms.settings.email_help'));
        $this->post('/install', [
            'site_locale' => 'en',
            'site_mode' => SiteMode::MODE_LINK_IN_BIO,
            'site_title' => 'Client Site',
            'email' => '',
            'admin_name' => 'Dev',
            'admin_email' => 'Dev@Studio.test',
            'admin_password' => 'strongpass123',
            'admin_password_confirmation' => 'strongpass123',
            'site_url' => 'https://example.test',
            'load_demo' => '1',
        ])->assertRedirect('/admin');

        Cms::flushMemoryCache();
        $this->assertSame('', (string) Cms::setting('email'));
        $this->assertSame('dev@studio.test', Cms::setting('notify_email_to'));
        $this->get('/')->assertOk()->assertSee('Client Site')->assertDontSee('dev@studio.test', false);
        $this->get('/admin/settings')->assertOk()->assertSee(__('cms.settings.email_help'));
    }

    public function test_running_cli_setup_again_keeps_the_contact_email(): void
    {
        $setup = fn () => $this->artisan('cms:install', [
            '--mode' => SiteMode::MODE_BUSINESS, '--locale' => 'en', '--title' => 'Site', '--whatsapp' => '60123456789',
            '--admin-name' => 'Dev', '--admin-email' => 'dev@studio.test', '--admin-password' => 'kopipass123', '--force' => true,
        ])->assertSuccessful()->run();

        $setup();
        $this->assertSame('', (string) Cms::setting('email'));

        // The example address from the sample data goes, and the login email doesn't take its place.
        Cms::setSetting('email', 'hello@example.com', 'contact');
        $setup();
        $this->assertSame(['', 'dev@studio.test'], [(string) Cms::setting('email'), Cms::setting('notify_email_to')]);

        Cms::setSetting('email', 'hello@client.test', 'contact');
        Cms::setSetting('notify_email_to', '', 'notifications');
        $setup();
        $this->assertSame(['hello@client.test', ''], [Cms::setting('email'), (string) Cms::setting('notify_email_to')]);
    }

    public function test_cli_installer_configures_site_mode_and_admin(): void
    {
        $this->artisan('cms:install', [
            '--mode' => SiteMode::MODE_LINK_IN_BIO,
            '--locale' => 'ms',
            '--title' => 'Kopi Sentral Bio',
            '--whatsapp' => '60123456789',
            '--admin-name' => 'Owner',
            '--admin-email' => 'owner@kopi.test',
            '--admin-password' => 'kopipass123',
            '--force' => true,
        ])->assertSuccessful();

        Cms::flushMemoryCache();
        $this->assertSame(SiteMode::MODE_LINK_IN_BIO, SiteMode::current());
        $this->assertSame('starter', Cms::activeTheme());
        $this->assertTrue(Cms::moduleEnabled('bio_links'));
        $this->assertDatabaseHas('users', ['email' => 'owner@kopi.test', 'role' => User::ROLE_SUPER_ADMIN]);
        $this->assertGreaterThan(0, BioLink::count());

        $this->get('/')->assertOk()->assertSee('Kopi Sentral Bio')->assertSee('Chat on WhatsApp');
    }

    public function test_super_admin_can_apply_all_six_starter_blueprints_without_losing_data(): void
    {
        $this->seed();
        Cms::flushMemoryCache();

        foreach (SiteMode::keys() as $mode) {
            $res = SiteMode::apply($mode, switchTheme: true, seedDemoIfEmpty: true);
            $this->assertTrue($res['ok']);
            $this->assertSame('starter', Cms::activeTheme());
            $this->get('/')->assertOk()->assertSee('Nusa Digital Studio');
        }

        // Data from all modules MUST remain preserved in SQLite
        $this->assertGreaterThan(0, BioLink::count());
        $this->assertGreaterThan(0, GalleryItem::count());
        $this->assertGreaterThan(0, Product::count());
    }

    public function test_link_in_bio_crud_and_click_tracking(): void
    {
        $this->seed();
        SiteMode::apply(SiteMode::MODE_LINK_IN_BIO);

        $editor = User::where('email', 'client@example.com')->firstOrFail();

        $this->actingAs($editor)->post('/admin/bio-links', [
            'title' => 'Shopee Official Store',
            'subtitle' => 'Free shipping vouchers',
            'url' => 'https://shopee.com.my/example',
            'icon' => '🛒',
            'button_style' => BioLink::STYLE_HIGHLIGHT,
            'sort_order' => 1,
            'is_active' => '1',
        ])->assertRedirect('/admin/bio-links');

        $link = BioLink::where('title', 'Shopee Official Store')->firstOrFail();

        $this->get('/')->assertOk()->assertSee('Shopee Official Store');

        $this->get(route('bio.go', $link))->assertRedirect('https://shopee.com.my/example');
        $this->assertSame(1, $link->fresh()->click_count);
    }

    public function test_gallery_crud_and_lightbox_frontend(): void
    {
        $this->seed();
        SiteMode::apply(SiteMode::MODE_GALLERY);

        $editor = User::where('email', 'client@example.com')->firstOrFail();

        $this->actingAs($editor)->post('/admin/gallery', [
            'title' => 'KL Skyline Dusk',
            'category' => 'Photography',
            'image_url' => '/themes/starter/images/hero-placeholder.svg',
            'caption' => 'Captured from Bukit Bintang.',
            'sort_order' => 1,
            'is_published' => '1',
        ])->assertRedirect('/admin/gallery');

        $this->get('/')
            ->assertOk()
            ->assertSee('KL Skyline Dusk')
            ->assertSee('Photography')
            ->assertSee('mc-lightbox');
    }

    public function test_ecommerce_catalog_server_side_checkout_and_order_management(): void
    {
        $this->seed();
        SiteMode::apply(SiteMode::MODE_ECOMMERCE);
        Cms::setSetting('shop_enable_duitnow', '1', 'shop');
        Cms::setSetting('shop_bank_name', 'Maybank', 'shop');
        Cms::setSetting('shop_bank_account', '512345678901', 'shop');
        Cms::flushMemoryCache();

        $editor = User::where('email', 'client@example.com')->firstOrFail();

        $this->actingAs($editor)->post('/admin/products', [
            'name' => 'Matcha Latte Tin',
            'category' => 'Drinks',
            'price' => '45.50',
            'compare_price' => '55.00',
            'short_description' => 'Ceremonial grade Uji matcha.',
            'stock_status' => Product::STOCK_IN_STOCK,
            'is_active' => '1',
        ])->assertRedirect();

        $product = Product::where('name', 'Matcha Latte Tin')->firstOrFail();
        $this->assertSame(4550, $product->price_sen);

        $this->get('/')->assertOk()->assertSee('Matcha Latte Tin')->assertSee('RM 45.50');

        // Checkout with DuitNow QR computes total server-side (2 * 4550 = 9100 = RM 91.00)
        $checkout = $this->postJson('/cms-shop/checkout', [
            'customer_name' => 'Nurul Huda',
            'customer_phone' => '0123456789',
            'customer_address' => 'Subang Jaya, Selangor',
            'payment_method' => 'duitnow_qr',
            'items' => [
                ['product_id' => $product->id, 'qty' => 2],
            ],
        ]);

        $checkout->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('total_sen', 9100)
            ->assertJsonPath('total_formatted', 'RM 91.00')
            ->assertJsonPath('payment.method', 'duitnow_qr')
            ->assertJsonPath('payment.bank_name', 'Maybank');

        $order = Order::firstOrFail();
        $this->assertSame(Order::PAYMENT_PENDING, $order->payment_status);

        // Admin marks order as paid & completed
        $this->actingAs($editor)->patch("/admin/orders/{$order->id}/status", [
            'order_status' => Order::STATUS_COMPLETED,
            'payment_status' => Order::PAYMENT_PAID,
            'payment_reference' => 'DN-998811',
        ])->assertRedirect('/admin/orders');

        $order->refresh();
        $this->assertSame(Order::STATUS_COMPLETED, $order->order_status);
        $this->assertSame(Order::PAYMENT_PAID, $order->payment_status);
        $this->assertNotNull($order->paid_at);

        // Out-of-stock product cannot be checked out
        $product->update(['stock_status' => Product::STOCK_OUT_OF_STOCK]);
        $this->postJson('/cms-shop/checkout', [
            'customer_name' => 'Test Buyer',
            'customer_phone' => '0111111111',
            'payment_method' => 'whatsapp',
            'items' => [
                ['product_id' => $product->id, 'qty' => 1],
            ],
        ])->assertStatus(422);
    }

    public function test_blog_category_filtering_and_one_click_vibe_preset(): void
    {
        $this->seed();
        SiteMode::apply(SiteMode::MODE_BLOG);

        $editor = User::where('email', 'client@example.com')->firstOrFail();

        $this->actingAs($editor)->post('/admin/posts', [
            'title' => 'Panduan Membina Web Pantas',
            'category' => 'Tutorial',
            'excerpt' => 'Ringkas dan padat.',
            'body' => '<p>Isi kandungan tutorial.</p>',
            'status' => Post::STATUS_PUBLISHED,
        ])->assertRedirect();

        $this->get('/?category=Tutorial')
            ->assertOk()
            ->assertSee('Panduan Membina Web Pantas')
            ->assertDontSee('Welcome to Our New Website');

        // Apply one-click Universal Mood Preset on starter theme
        $this->actingAs($editor)->post('/admin/design/preset', [
            'preset' => 'emerald_trust',
        ])->assertRedirect('/admin/design');

        Cms::flushMemoryCache();
        $tokens = ThemeManager::getTokens('starter');
        $this->assertSame('#047857', $tokens['accent_color']);
        $this->assertDatabaseHas('revisions', [
            'resource_type' => Revision::TYPE_THEME_TOKENS,
            'resource_key' => 'starter',
        ]);
    }

    public function test_subfolder_installation_redirects_to_subfolder_install_and_resolves_media_urls(): void
    {
        $request = new Request(
            [],
            [],
            [],
            [],
            [],
            [
                'REQUEST_METHOD' => 'GET',
                'HTTP_HOST' => 'dhiyafaris.com',
                'HTTPS' => 'on',
                'SERVER_PORT' => 443,
                'SCRIPT_NAME' => '/web/index.php',
                'PHP_SELF' => '/web/index.php',
                'SCRIPT_FILENAME' => public_path('index.php'),
                'REQUEST_URI' => '/web/',
            ]
        );

        $this->assertSame('/web', $request->getBaseUrl());
        $this->assertSame('/', $request->getPathInfo());

        $kernel = $this->app->make(Kernel::class);
        $response = $kernel->handle($request);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('https://dhiyafaris.com/web/install', $response->headers->get('Location'));
        $this->assertSame('/web/theme-assets/starter/images/hero-placeholder.svg', Cms::resolvePublicUrl('/themes/starter/images/hero-placeholder.svg'));
        $this->assertSame('/web/theme-assets/starter/images/hero-placeholder.svg', Cms::resolvePublicUrl('/theme-assets/starter/images/hero-placeholder.svg'));
    }
}

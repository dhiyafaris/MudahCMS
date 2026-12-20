<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Cms;
use App\Support\ImageVariants;
use App\Support\SiteMode;
use App\Support\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use ReflectionMethod;
use Tests\TestCase;

/** Stock, subfolder and image fixes found in the v1.1.3 pre-release review. */
class ReleaseReviewFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        SiteMode::apply(SiteMode::MODE_ECOMMERCE);
        Cms::setSetting('whatsapp', '60123456789', 'general');
        Cms::flushMemoryCache();
        $this->editor = User::where('email', 'client@example.com')->firstOrFail();
    }

    private function product(int $stock): Product
    {
        return Product::create([
            'name' => 'Kopi Tin', 'slug' => 'kopi-tin-'.uniqid(), 'price_sen' => 1500,
            'stock_status' => Product::STOCK_IN_STOCK, 'stock_qty' => $stock, 'is_active' => true,
        ]);
    }

    private function buy(Product $p, int $qty): Order
    {
        $this->postJson('/cms-shop/checkout', [
            'customer_name' => 'Aina', 'customer_phone' => '0123456789', 'payment_method' => 'whatsapp',
            'items' => [['product_id' => $p->id, 'qty' => $qty]],
        ])->assertOk();

        return Order::latest('id')->firstOrFail();
    }

    private function setStatus(Order $order, string $status): void
    {
        $this->actingAs($this->editor)->patch(route('admin.orders.update-status', $order), [
            'order_status' => $status, 'payment_status' => Order::PAYMENT_UNPAID,
        ])->assertRedirect();
    }

    public function test_orders_from_before_the_upgrade_never_move_stock(): void
    {
        $p = $this->product(5);
        // v1.1.2 orders never took stock, so their lines carry no 'stock' flag.
        $old = Order::create([
            'order_number' => 'ORD-20261201-AAAA', 'customer_name' => 'Old', 'customer_phone' => '0123',
            'items_json' => [['product_id' => $p->id, 'name' => 'Kopi Tin', 'price_sen' => 1500, 'qty' => 2, 'subtotal_sen' => 3000]],
            'subtotal_sen' => 3000, 'total_sen' => 3000, 'currency' => 'MYR', 'payment_method' => 'whatsapp',
            'payment_status' => Order::PAYMENT_UNPAID, 'order_status' => Order::STATUS_NEW,
        ]);

        $this->setStatus($old, Order::STATUS_CANCELLED);
        $this->assertSame(5, $p->refresh()->stock_qty);
        $this->setStatus($old, Order::STATUS_CONFIRMED);
        $this->assertSame(5, $p->refresh()->stock_qty);
        $this->actingAs($this->editor)->delete(route('admin.orders.destroy', $old))->assertRedirect();
        $this->assertSame(5, $p->refresh()->stock_qty);
    }

    public function test_deleting_an_open_order_gives_its_stock_back_once(): void
    {
        $p = $this->product(5);
        $open = $this->buy($p, 2);
        $this->assertSame(3, $p->refresh()->stock_qty);

        $this->actingAs($this->editor)->delete(route('admin.orders.destroy', $open))->assertRedirect();
        $this->assertSame(5, $p->refresh()->stock_qty);

        $cancelled = $this->buy($p, 1);
        $this->setStatus($cancelled, Order::STATUS_CANCELLED);
        $this->assertSame(5, $p->refresh()->stock_qty);
        $this->actingAs($this->editor)->delete(route('admin.orders.destroy', $cancelled))->assertRedirect();
        $this->assertSame(5, $p->refresh()->stock_qty, 'a cancelled order already gave its stock back');
    }

    public function test_reopening_an_order_marks_low_stock_again(): void
    {
        $p = $this->product(5);
        $order = $this->buy($p, 2);
        $this->assertSame(Product::STOCK_LOW_STOCK, $p->refresh()->stock_status);

        $this->setStatus($order, Order::STATUS_CANCELLED);
        $this->assertSame(Product::STOCK_IN_STOCK, $p->refresh()->stock_status);

        $this->setStatus($order, Order::STATUS_CONFIRMED);
        $p->refresh();
        $this->assertSame(3, $p->stock_qty);
        $this->assertSame(Product::STOCK_LOW_STOCK, $p->stock_status);
    }

    public function test_paths_saved_at_one_address_of_a_subfolder_site_work_at_the_other(): void
    {
        // A site in /web also answers at /web/public. A logo picked while the admin was open at one
        // address must still load when the page is opened at the other.
        $this->app->instance('request', Request::create('http://example.test/web/public/', 'GET', server: [
            'SCRIPT_NAME' => '/web/public/index.php', 'SCRIPT_FILENAME' => public_path('index.php'),
        ]));
        $this->assertSame('/web/public/uploads/logo.png', Cms::resolvePublicUrl('/web/uploads/logo.png'));
        $this->assertSame('/web/public/uploads/logo.png', Cms::resolvePublicUrl('/web/public/uploads/logo.png'));
        $this->assertSame('/web/public/about', Cms::resolvePublicUrl('/about'));
        $this->assertSame('uploads/logo.png', Cms::uploadPath('/web/uploads/logo.png'));

        $this->app->instance('request', Request::create('http://example.test/web/', 'GET', server: [
            'SCRIPT_NAME' => '/web/index.php', 'SCRIPT_FILENAME' => public_path('index.php'),
        ]));
        $this->assertSame('/web/uploads/logo.png', Cms::resolvePublicUrl('/web/public/uploads/logo.png'));
        $this->assertSame('/web/uploads/logo.png', Cms::resolvePublicUrl('/web/uploads/logo.png'));
        $this->assertSame('/web/webinar', Cms::resolvePublicUrl('/webinar'), 'Only whole folder names are treated as the site folder.');
        $this->assertSame('https://cdn.example.com/a.png', Cms::resolvePublicUrl('https://cdn.example.com/a.png'));
        $this->assertSame('uploads/logo.png', Cms::uploadPath('/web/public/uploads/logo.png'));
        $this->assertNull(Cms::uploadPath('/web/public/uploads/../.env'));

        // At the domain root, an address through /public still works.
        $this->app->instance('request', Request::create('http://example.test/', 'GET', server: [
            'SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => public_path('index.php'),
        ]));
        $this->assertSame('/uploads/logo.png', Cms::resolvePublicUrl('/public/uploads/logo.png'));
        $this->assertSame('/uploads/logo.png', Cms::resolvePublicUrl('/uploads/logo.png'));
    }

    public function test_root_htaccess_removes_trailing_slashes_before_routing_into_public(): void
    {
        $htaccess = (string) file_get_contents(base_path('.htaccess'));
        $redirect = strpos($htaccess, 'RewriteRule ^ %1 [L,R=301]');

        $this->assertNotFalse($redirect);
        $this->assertLessThan(strpos($htaccess, 'RewriteRule ^(.*)$ public/$1 [L]'), $redirect);
        $this->assertGreaterThan(strpos($htaccess, 'RewriteRule ^\. - [F,L]'), $redirect, 'Blocked files stay blocked first.');
    }

    public function test_upload_urls_and_share_images_work_on_a_site_in_a_subfolder(): void
    {
        $request = Request::create('http://example.test/sub/', 'GET', server: [
            'SCRIPT_NAME' => '/sub/index.php',
            'SCRIPT_FILENAME' => public_path('index.php'),
        ]);
        $this->app->instance('request', $request);
        $this->assertSame('/sub', $request->getBaseUrl());

        $this->assertSame('uploads/2026/12/a.jpg', Cms::uploadPath('/sub/uploads/2026/12/a.jpg'));
        $this->assertSame('uploads/2026/12/a.jpg', Cms::uploadPath('/uploads/2026/12/a.jpg'));
        $this->assertNull(Cms::uploadPath('/sub/uploads/../.env'));
        $this->assertNull(Cms::uploadPath('/sub/theme-assets/x.png'));

        Media::create([
            'filename' => 'a.jpg', 'original_name' => 'shop-front.jpg', 'path' => 'uploads/2026/12/a.jpg',
            'mime_type' => 'image/jpeg', 'size' => 10, 'width' => 800, 'height' => 600, 'alt_text' => 'Our shop front',
        ]);
        Media::flushAltCache();
        $this->assertSame('Our shop front', Media::altFor('/sub/uploads/2026/12/a.jpg'));

        $absolute = new ReflectionMethod(ThemeManager::class, 'absoluteUrl');
        $this->assertSame('http://example.test/sub/uploads/2026/12/a.jpg', $absolute->invoke(null, '/sub/uploads/2026/12/a.jpg'));
        $this->assertSame('http://example.test/sub/uploads/2026/12/a.jpg', $absolute->invoke(null, '/uploads/2026/12/a.jpg'));
    }

    public function test_images_too_big_for_the_memory_limit_are_skipped_not_fatal(): void
    {
        $canResize = new ReflectionMethod(ImageVariants::class, 'canResize');
        $old = ini_get('memory_limit');
        try {
            ini_set('memory_limit', (string) (memory_get_usage() + 40 * 1024 * 1024));
            $this->assertTrue($canResize->invoke(null, 1200, 800));
            $this->assertFalse($canResize->invoke(null, 4000, 3000), 'needs about 60 MB decoded');
            ini_set('memory_limit', '-1');
            $this->assertTrue($canResize->invoke(null, 4000, 3000));
        } finally {
            ini_set('memory_limit', $old);
        }
    }
}

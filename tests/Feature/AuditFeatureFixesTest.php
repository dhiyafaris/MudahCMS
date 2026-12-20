<?php

namespace Tests\Feature;

use App\Models\BioLink;
use App\Models\Media;
use App\Models\Order;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Revision;
use App\Models\Setting;
use App\Models\User;
use App\Support\Cms;
use App\Support\PageBuilder\SectionRenderer;
use App\Support\Payments\PaymentManager;
use App\Support\SiteMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditFeatureFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('role', 'super_admin')->firstOrFail();
    }

    private function setting(string $key, string $value, string $group = 'general'): void
    {
        Cms::setSetting($key, $value, $group);
        Cms::flushMemoryCache();
    }

    public function test_deleting_a_sold_order_keeps_stock_but_an_open_one_gives_it_back(): void
    {
        $p = Product::create(['name' => 'Kek', 'slug' => 'kek', 'price_sen' => 1000, 'stock_status' => Product::STOCK_IN_STOCK, 'stock_qty' => 3, 'is_active' => true]);
        $line = [['product_id' => $p->id, 'qty' => 2, 'stock' => true, 'name' => 'Kek', 'subtotal_sen' => 2000]];
        $make = fn (string $status, string $payment) => Order::create([
            'order_number' => 'T'.random_int(1000, 9999), 'customer_name' => 'A', 'customer_phone' => '0123',
            'items_json' => $line, 'total_sen' => 2000, 'payment_method' => 'whatsapp',
            'order_status' => $status, 'payment_status' => $payment,
        ]);

        $this->actingAs($this->admin)->delete(route('admin.orders.destroy', $make(Order::STATUS_COMPLETED, Order::PAYMENT_PAID)));
        $this->actingAs($this->admin)->delete(route('admin.orders.destroy', $make(Order::STATUS_CONFIRMED, Order::PAYMENT_PAID)));
        $this->assertSame(3, $p->fresh()->stock_qty);

        $this->actingAs($this->admin)->delete(route('admin.orders.destroy', $make(Order::STATUS_NEW, Order::PAYMENT_UNPAID)));
        $this->assertSame(5, $p->fresh()->stock_qty);
    }

    public function test_restoring_a_version_keeps_the_current_one_first(): void
    {
        $post = Post::create(['title' => 'Old', 'slug' => 'old-x', 'body' => '<p>old</p>', 'status' => Post::STATUS_DRAFT, 'category' => 'Tips', 'author_id' => $this->admin->id]);
        $rev = Revision::record(Revision::TYPE_POST, (string) $post->id, 'Old', $post->revisionPayload(), $this->admin->id);
        $post->update(['title' => 'New', 'body' => '<p>new</p>', 'category' => 'News']);

        $this->actingAs($this->admin)->post(route('admin.revisions.restore', $rev))->assertSessionHasNoErrors();

        $post->refresh();
        $this->assertSame('Old', $post->title);
        $this->assertSame('Tips', $post->category);
        $kept = Revision::query()->where('resource_key', (string) $post->id)->latest('id')->first();
        $this->assertSame('New', $kept->payload['title']);
        $this->assertSame('News', $kept->payload['category']);
    }

    public function test_design_reset_can_be_undone_including_fonts_and_footer(): void
    {
        $this->setting('design_heading_font', 'poppins', 'design');
        $this->setting('footer_bg_color', '#123456', 'design');

        $this->actingAs($this->admin)->post(route('admin.design.reset'));
        $this->assertNotSame('#123456', Cms::setting('footer_bg_color', ''));

        $rev = Revision::query()->where('resource_type', Revision::TYPE_THEME_TOKENS)->latest('id')->firstOrFail();
        $this->actingAs($this->admin)->post(route('admin.revisions.restore', $rev))->assertSessionHasNoErrors();
        Cms::flushMemoryCache();
        $this->assertSame('poppins', Cms::setting('design_heading_font', ''));
        $this->assertSame('#123456', Cms::setting('footer_bg_color', ''));
    }

    public function test_duitnow_follows_the_owners_tick(): void
    {
        $this->setting('shop_duitnow_qr', '/uploads/qr.png', 'shop');
        $this->setting('shop_enable_duitnow', '0', 'shop');
        $this->assertArrayNotHasKey('duitnow_qr', PaymentManager::availableMethods());

        $this->setting('shop_enable_duitnow', '1', 'shop');
        $this->assertArrayHasKey('duitnow_qr', PaymentManager::availableMethods());

        $this->setting('shop_duitnow_qr', '', 'shop');
        $this->assertArrayNotHasKey('duitnow_qr', PaymentManager::availableMethods());
    }

    public function test_switched_off_modules_are_closed_to_visitors(): void
    {
        $post = Post::query()->where('status', Post::STATUS_PUBLISHED)->firstOrFail();
        $this->get('/'.Cms::blogSlug().'/'.$post->slug)->assertOk();

        $this->setting('module_blog', '0', 'modules');
        $this->get('/'.Cms::blogSlug())->assertNotFound();
        $this->get('/'.Cms::blogSlug().'/'.$post->slug)->assertNotFound();
    }

    public function test_a_moved_blog_sends_old_links_to_the_new_address(): void
    {
        $post = Post::query()->where('status', Post::STATUS_PUBLISHED)->firstOrFail();
        $old = Cms::blogSlug();
        $this->actingAs($this->admin)->put(route('admin.posts.blog-settings'), ['blog_label' => 'Stories', 'blog_slug' => 'stories']);
        Cms::flushMemoryCache();
        $this->assertSame([$old], Cms::previousBlogSlugs());

        // Routes are built once per request from the saved address, so check with an earlier
        // address the test app has no fixed route for.
        $this->setting('blog_slug_history', json_encode(['old-blog']), 'technical');
        auth()->logout();
        $this->get('/old-blog/'.$post->slug)->assertStatus(301)->assertRedirect(route('news.show', $post->slug));
        $this->get('/old-blog')->assertStatus(301)->assertRedirect(route('news.index'));
    }

    public function test_counted_stock_of_zero_is_sold_out(): void
    {
        $p = new Product(['is_active' => true, 'stock_status' => Product::STOCK_IN_STOCK, 'stock_qty' => 0]);
        $this->assertFalse($p->isAvailable());
        $p->stock_qty = null;
        $this->assertTrue($p->isAvailable());
    }

    public function test_page_addresses_avoid_the_blog_and_admin_paths(): void
    {
        $this->assertNotSame(Cms::blogSlug(), Page::generateUniqueSlug(Cms::blogSlug()));
        $this->assertNotSame('admin', Page::generateUniqueSlug('admin'));
        $this->assertNotSame('config', Page::generateUniqueSlug('config'));
    }

    public function test_gallery_refuses_an_image_address_the_cleaner_throws_away(): void
    {
        $this->actingAs($this->admin)->post(route('admin.gallery.store'), ['title' => 'X', 'image_url' => 'javascript:alert(1)'])
            ->assertSessionHasErrors('image_url');
    }

    public function test_media_in_use_is_not_deleted_without_a_second_yes(): void
    {
        $media = Media::create(['filename' => 'pic.jpg', 'original_name' => 'pic.jpg', 'path' => 'uploads/2026/12/pic.jpg', 'mime_type' => 'image/jpeg', 'size' => 10]);
        Page::create(['title' => 'About', 'slug' => 'about-pic', 'body' => '<p><img src="/uploads/2026/12/pic.jpg"></p>', 'status' => Page::STATUS_PUBLISHED]);

        $this->assertNotSame([], $media->usedIn());
        $this->actingAs($this->admin)->delete(route('admin.media.destroy', $media))->assertSessionHas('media_in_use');
        $this->assertNotNull($media->fresh());

        $this->actingAs($this->admin)->delete(route('admin.media.destroy', $media), ['confirm_in_use' => '1']);
        $this->assertNull($media->fresh());
    }

    public function test_orders_keep_the_shops_own_currency(): void
    {
        SiteMode::apply(SiteMode::MODE_ECOMMERCE);
        $this->setting('whatsapp', '60123456789');
        $this->setting('shop_currency', 'SGD', 'shop');
        $p = Product::create(['name' => 'Kek', 'slug' => 'kek2', 'price_sen' => 1000, 'stock_status' => Product::STOCK_IN_STOCK, 'is_active' => true]);

        $this->postJson('/cms-shop/checkout', [
            'customer_name' => 'A', 'customer_phone' => '0123', 'payment_method' => 'whatsapp',
            'items' => [['product_id' => $p->id, 'qty' => 1]],
        ])->assertOk();
        $this->assertSame('SGD', Order::query()->latest('id')->value('currency'));
    }

    public function test_client_sites_get_their_own_tab_icon_and_error_pages(): void
    {
        $this->setting('site_title', 'Kedai Ali');
        $icon = rawurldecode(Cms::faviconHref('Kedai Ali'));
        $this->assertStringContainsString('>K</text>', $icon);

        $this->get('/no-such-page-here')->assertNotFound()->assertSee('Kedai Ali')->assertDontSee('Laravel');
    }

    public function test_typed_links_gain_the_site_folder_only_when_they_are_site_paths(): void
    {
        $this->assertSame('https://x.test/a', Cms::siteHref('https://x.test/a'));
        $this->assertSame('#top', Cms::siteHref('#top'));
        $this->assertSame('//evil.test', Cms::siteHref('//evil.test'));
        $this->assertSame(Cms::resolvePublicUrl('/contact'), Cms::siteHref('/contact'));
    }

    public function test_duitnow_stays_on_for_shops_that_never_saved_the_tick(): void
    {
        $this->setting('shop_bank_account', '1234567890', 'shop');
        Setting::query()->where('key', 'shop_enable_duitnow')->delete();
        Cms::flushMemoryCache();

        $this->assertTrue(PaymentManager::duitnowTicked());
        $this->assertArrayHasKey('duitnow_qr', PaymentManager::availableMethods());
        // The Settings form shows it ticked, so saving any other field keeps it on.
        $this->actingAs($this->admin)->get(route('admin.settings.edit'))
            ->assertSee('name="shop_enable_duitnow" value="1" checked', false);
    }

    public function test_unchecked_transfer_orders_give_their_stock_back_later(): void
    {
        $this->setting('shop_hold_hours', '24', 'shop');
        $p = Product::create(['name' => 'Kek', 'slug' => 'kek3', 'price_sen' => 1000, 'stock_status' => Product::STOCK_IN_STOCK, 'stock_qty' => 1, 'is_active' => true]);
        $order = Order::create([
            'order_number' => 'TH1', 'customer_name' => 'A', 'customer_phone' => '0123',
            'items_json' => [['product_id' => $p->id, 'qty' => 2, 'stock' => true, 'name' => 'Kek', 'subtotal_sen' => 2000]],
            'total_sen' => 2000, 'payment_method' => 'duitnow_qr',
            'order_status' => Order::STATUS_NEW, 'payment_status' => Order::PAYMENT_PENDING,
        ]);

        $order->forceFill(['created_at' => now()->subHours(30)])->save();
        Order::releaseExpiredHolds();
        $this->assertSame(Order::STATUS_NEW, $order->fresh()->order_status);

        $order->forceFill(['created_at' => now()->subHours(73)])->save();
        Order::releaseExpiredHolds();
        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->order_status);
        $this->assertSame(3, $p->fresh()->stock_qty);
    }

    public function test_a_page_may_keep_an_address_it_already_has(): void
    {
        $this->assertNotContains('sitemap', Page::reservedSlugs());
        $this->assertContains('admin', Page::reservedSlugs());
        $this->assertNotContains('config', Page::reservedSlugs('config'));
    }

    public function test_media_search_matches_underscores_literally(): void
    {
        Media::create(['filename' => 'a.jpg', 'original_name' => 'IMG_2034.jpg', 'path' => 'uploads/a.jpg', 'mime_type' => 'image/jpeg', 'size' => 1]);
        Media::create(['filename' => 'b.jpg', 'original_name' => 'IMGX2034.jpg', 'path' => 'uploads/b.jpg', 'mime_type' => 'image/jpeg', 'size' => 1]);

        $items = $this->actingAs($this->admin)->getJson(route('admin.media.json', ['q' => 'IMG_2034']))->json('items');
        $this->assertCount(1, $items);
    }

    public function test_contact_buttons_never_jump_to_a_missing_form(): void
    {
        $this->setting('whatsapp', '60123456789');
        $sections = [['type' => 'button', 'id' => 's1', 'data' => ['text' => 'Contact', 'url' => '#contact']]];
        $html = SectionRenderer::render($sections);
        $this->assertStringNotContainsString('href="#contact"', $html);

        $sections[] = ['type' => 'heading', 'id' => 's2', 'data' => ['title' => 'Hi', 'anchor' => 'contact']];
        $html = SectionRenderer::render($sections);
        $this->assertStringContainsString('href="#contact"', $html);
    }

    public function test_old_orders_keep_the_currency_they_were_placed_in(): void
    {
        $this->setting('shop_currency', 'RM', 'shop');
        $order = new Order(['currency' => 'SGD', 'total_sen' => 1000]);
        $this->assertSame('SGD 10.00', $order->formattedTotal());
        $order->currency = 'MYR';
        $this->assertSame('RM 10.00', $order->formattedTotal());
    }

    public function test_bio_links_close_with_their_module(): void
    {
        $link = BioLink::create(['title' => 'Shop', 'url' => 'https://example.test', 'is_active' => true]);
        $this->setting('module_bio_links', '0', 'modules');
        $this->get(route('bio.go', $link))->assertNotFound();
    }
}

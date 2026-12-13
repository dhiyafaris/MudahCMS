<?php

namespace Tests\Feature;

use App\Models\AddonState;
use App\Models\FormSubmission;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\AddonManager;
use App\Support\Cms;
use App\Support\SiteMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ShopAndFormsHardeningTest extends TestCase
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

    private function product(?int $stock = null): Product
    {
        return Product::create([
            'name' => 'Kopi Tin',
            'slug' => 'kopi-tin-'.uniqid(),
            'price_sen' => 1500,
            'stock_status' => Product::STOCK_IN_STOCK,
            'stock_qty' => $stock,
            'is_active' => true,
        ]);
    }

    /** @param  list<array{product_id:int, qty:int}>  $items */
    private function checkout(array $items, array $extra = [])
    {
        return $this->postJson('/cms-shop/checkout', array_merge([
            'customer_name' => 'Aina',
            'customer_phone' => '0123456789',
            'payment_method' => 'whatsapp',
            'items' => $items,
        ], $extra));
    }

    public function test_repeated_cart_lines_become_one_line(): void
    {
        $p = $this->product();

        $this->checkout([['product_id' => $p->id, 'qty' => 1], ['product_id' => $p->id, 'qty' => 2]])
            ->assertOk()->assertJsonPath('total_sen', 4500);

        $items = Order::firstOrFail()->items_json;
        $this->assertCount(1, $items);
        $this->assertSame(3, $items[0]['qty']);
    }

    public function test_stock_is_checked_taken_on_order_and_returned_on_cancel(): void
    {
        $p = $this->product(stock: 2);

        $this->checkout([['product_id' => $p->id, 'qty' => 3]])
            ->assertStatus(422)->assertJsonPath('message', __('cms.shop.not_enough_stock', ['name' => 'Kopi Tin', 'left' => 2]));
        $this->assertSame(0, Order::count());

        $this->checkout([['product_id' => $p->id, 'qty' => 2]])->assertOk();
        $p->refresh();
        $this->assertSame(0, $p->stock_qty);
        $this->assertSame(Product::STOCK_OUT_OF_STOCK, $p->stock_status);

        // Sold out: the next buyer is refused.
        $this->checkout([['product_id' => $p->id, 'qty' => 1]])->assertStatus(422);

        $order = Order::firstOrFail();
        $status = fn (string $s) => $this->actingAs($this->editor)->patch(route('admin.orders.update-status', $order), [
            'order_status' => $s, 'payment_status' => Order::PAYMENT_UNPAID,
        ])->assertRedirect();

        $status(Order::STATUS_CANCELLED);
        $p->refresh();
        $this->assertSame(2, $p->stock_qty);
        $this->assertSame(Product::STOCK_LOW_STOCK, $p->stock_status); // 2 left is at or below the default low-stock line (3)

        $status(Order::STATUS_CANCELLED); // saving again does not add stock twice
        $this->assertSame(2, $p->refresh()->stock_qty);

        $status(Order::STATUS_CONFIRMED); // re-opened: taken again
        $this->assertSame(0, $p->refresh()->stock_qty);
    }

    public function test_products_without_a_stock_count_stay_unlimited(): void
    {
        $p = $this->product();
        $this->checkout([['product_id' => $p->id, 'qty' => 50]])->assertOk();
        $this->assertNull($p->refresh()->stock_qty);
    }

    public function test_shop_refuses_orders_when_there_is_no_way_to_pay(): void
    {
        Cms::setSetting('whatsapp', '', 'general');
        Cms::flushMemoryCache();
        $p = $this->product();

        $this->checkout([['product_id' => $p->id, 'qty' => 1]])
            ->assertStatus(422)->assertJsonPath('message', __('cms.shop.checkout_closed'));
        $this->assertSame(0, Order::count());
    }

    public function test_whatsapp_order_returns_a_link_carrying_the_order(): void
    {
        $p = $this->product();
        $json = $this->checkout([['product_id' => $p->id, 'qty' => 1]])->assertOk()->json();

        $this->assertStringStartsWith('https://wa.me/60123456789?text=', $json['payment']['whatsapp_url']);
        $this->assertStringContainsString(rawurlencode($json['order_number']), $json['payment']['whatsapp_url']);
    }

    public function test_checkout_honeypot_matches_the_field_the_cart_sends(): void
    {
        $p = $this->product();
        $this->checkout([['product_id' => $p->id, 'qty' => 1]], ['_hp_website' => 'http://spam.test'])->assertStatus(422);
        $this->assertSame(0, Order::count());

        $this->get('/')->assertOk()->assertSee('name="_hp_website"', false);
    }

    public function test_number_fields_accept_large_values_and_same_labels_do_not_overwrite(): void
    {
        AddonState::updateOrCreate(['slug' => 'contact-form'], ['is_enabled' => true]);
        AddonManager::flushCache();

        $this->actingAs($this->editor)->put(route('admin.addons.settings.update', 'contact-form'), [
            'config' => ['heading' => 'Quote'],
            'form_fields_present' => '1',
            'ff_key' => ['budget', 'phone_a', 'phone_b'],
            'ff_label' => ['Budget', 'Phone', 'Phone'],
            'ff_type' => ['number', 'tel', 'tel'],
            'ff_placeholder' => ['', '', ''],
            'ff_options' => ['', '', ''],
            'ff_required' => [0 => '1'],
        ])->assertRedirect();
        AddonManager::flushCache();

        auth()->logout();
        $this->from('/')->post(route('cms.forms.submit', 'contact-form'), [
            'budget' => '15000.50', 'phone_a' => '011-111', 'phone_b' => '022-222',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $data = FormSubmission::latest('id')->firstOrFail()->data;
        $this->assertSame('15000.50', $data['Budget']);
        $this->assertSame('011-111', $data['Phone']);
        $this->assertSame('022-222', $data['Phone (2)']);
    }

    public function test_prices_with_more_than_two_decimals_are_refused(): void
    {
        $this->actingAs($this->editor)->post('/admin/products', [
            'name' => 'Odd Price', 'price' => '1.005',
            'stock_status' => Product::STOCK_IN_STOCK, 'is_active' => '1',
        ])->assertSessionHasErrors('price');

        $this->assertFalse(Product::where('name', 'Odd Price')->exists());
    }

    public function test_proxy_headers_are_only_trusted_when_configured(): void
    {
        Route::get('/_probe-ip', fn (Request $r) => $r->ip());
        $cloudflareEdge = ['REMOTE_ADDR' => '173.245.48.10'];
        $forwarded = ['X-Forwarded-For' => '203.0.113.9'];

        config(['cms.trusted_proxies' => '']);
        $this->withServerVariables($cloudflareEdge)->get('/_probe-ip', $forwarded)->assertSeeText('173.245.48.10');

        config(['cms.trusted_proxies' => 'cloudflare']);
        $this->withServerVariables($cloudflareEdge)->get('/_probe-ip', $forwarded)->assertSeeText('203.0.113.9');

        // A random server sending the header is still not believed.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->get('/_probe-ip', $forwarded)->assertSeeText('198.51.100.7');
    }
}

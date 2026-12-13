<?php

namespace Tests\Feature;

use App\Models\FormSubmission;
use App\Models\Order;
use App\Models\Product;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Cms;
use App\Support\Export\CsvExport;
use App\Support\NotificationService;
use App\Support\SiteMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class ShopStatusAndExportTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    /** @var list<Email> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        SiteMode::apply(SiteMode::MODE_ECOMMERCE);
        Cms::setSetting('whatsapp', '60123456789', 'general');
        Cms::flushMemoryCache();
        $this->editor = User::where('email', 'client@example.com')->firstOrFail();
    }

    /** Site email on; outgoing mail is captured and never really sent. */
    private function captureEmail(): void
    {
        NotificationService::saveConfig(['notify_email_mode' => 'cpanel', 'notify_email_to' => 'owner@example.com', 'notify_on_order' => '1']);
        Cms::flushMemoryCache();
        Event::listen(MessageSending::class, function (MessageSending $e) {
            $this->sent[] = $e->message;

            return false;
        });
    }

    private function product(?int $stock = null, string $name = 'Kopi Tin'): Product
    {
        return Product::create([
            'name' => $name,
            'slug' => 'p-'.uniqid(),
            'price_sen' => 1500,
            'stock_status' => Product::STOCK_IN_STOCK,
            'stock_qty' => $stock,
            'is_active' => true,
        ]);
    }

    private function checkout(Product $p, int $qty, array $extra = [])
    {
        return $this->postJson('/cms-shop/checkout', array_merge([
            'customer_name' => 'Aina Binti Ali',
            'customer_phone' => '0123456789',
            'customer_address' => '12 Jalan Rahsia',
            'payment_method' => 'whatsapp',
            'items' => [['product_id' => $p->id, 'qty' => $qty]],
        ], $extra));
    }

    public function test_buyer_gets_a_private_status_link_without_personal_details(): void
    {
        $p = $this->product();
        $url = $this->checkout($p, 2)->assertOk()->json('status_url');
        $this->assertIsString($url);

        $order = Order::firstOrFail();
        $this->assertNotNull($order->status_token_hash);
        $this->assertStringNotContainsString($order->status_token_hash, $url);

        $this->get($url)->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee($order->order_number)
            ->assertSee(__('cms.shop.order_status_new'))
            ->assertSee('Kopi Tin')
            ->assertDontSee('Aina Binti Ali')
            ->assertDontSee('0123456789')
            ->assertDontSee('Jalan Rahsia');

        $this->get(route('shop.order-status', ['number' => $order->order_number, 'token' => str_repeat('x', 40)]))->assertNotFound();

        $this->travel(Order::STATUS_LINK_DAYS + 1)->days();
        $this->get($url)->assertNotFound();
    }

    public function test_receipt_is_emailed_only_when_the_buyer_gives_an_email(): void
    {
        $this->captureEmail();
        $p = $this->product();

        $this->checkout($p, 1)->assertOk();
        $this->assertCount(0, collect($this->sent)->filter(fn ($m) => str_contains($m->getSubject(), 'Your order')));

        $url = $this->checkout($p, 1, ['customer_email' => 'aina@example.com'])->assertOk()->json('status_url');
        $receipt = collect($this->sent)->first(fn ($m) => $m->getTo()[0]->getAddress() === 'aina@example.com');
        $this->assertNotNull($receipt);
        $this->assertStringContainsString($url, $receipt->getTextBody());
    }

    public function test_low_stock_marks_the_product_and_alerts_once(): void
    {
        $this->captureEmail();
        Cms::setSetting('shop_low_stock', '3', 'shop');
        Cms::flushMemoryCache();
        $p = $this->product(stock: 6);

        $this->checkout($p, 2)->assertOk();
        $this->assertSame(Product::STOCK_IN_STOCK, $p->fresh()->stock_status);

        $this->checkout($p, 1)->assertOk();
        $this->assertSame(Product::STOCK_LOW_STOCK, $p->fresh()->stock_status);

        $this->checkout($p, 1)->assertOk();
        $alerts = collect($this->sent)->filter(fn ($m) => str_contains($m->getSubject(), 'Low stock'));
        $this->assertCount(1, $alerts);
        $this->assertStringContainsString('Kopi Tin: 3 left', $alerts->first()->getTextBody());

        // Cancelling the orders puts the stock back above the line.
        foreach (Order::all() as $order) {
            $this->actingAs($this->editor)->patch(route('admin.orders.update-status', $order), [
                'payment_status' => $order->payment_status,
                'order_status' => Order::STATUS_CANCELLED,
            ]);
        }
        $this->assertSame(6, $p->fresh()->stock_qty);
        $this->assertSame(Product::STOCK_IN_STOCK, $p->fresh()->stock_status);
    }

    public function test_orders_export_as_csv_with_formula_cells_neutralised(): void
    {
        $p = $this->product();
        $this->checkout($p, 1, ['customer_name' => '=HYPERLINK("http://evil.test","x")'])->assertOk();

        $res = $this->actingAs($this->editor)->get(route('admin.orders.export'));
        $res->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $res->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString(Order::firstOrFail()->order_number, $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertTrue(SecurityLog::where('event', 'orders_exported')->exists());

        $this->assertSame("'+1", CsvExport::cell('+1'));
        $this->assertSame('Aina', CsvExport::cell('Aina'));
    }

    public function test_form_messages_export_puts_each_field_in_its_own_column(): void
    {
        FormSubmission::create(['addon_slug' => 'contact-form', 'form_title' => 'Contact', 'data' => ['Name' => 'Ali', 'Message' => 'Hi'], 'page_url' => '/']);
        FormSubmission::create(['addon_slug' => 'contact-form', 'form_title' => 'Contact', 'data' => ['Name' => 'Siti', 'Budget' => '500'], 'page_url' => '/']);

        $csv = $this->actingAs($this->editor)->get(route('admin.submissions.export'))->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim(substr($csv, 3)))));

        $this->assertSame('Date,Form,Page,Name,Message,Budget', $lines[0]);
        $this->assertCount(3, $lines);
        $this->assertTrue(SecurityLog::where('event', 'form_messages_exported')->exists());
    }

    public function test_guests_cannot_export(): void
    {
        $this->get(route('admin.orders.export'))->assertRedirect();
        $this->get(route('admin.submissions.export'))->assertRedirect();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Support\Cms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderStatusUpdateTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
        $this->editor = User::where('email', 'client@example.com')->firstOrFail();
    }

    private function makeOrder(array $overrides = []): Order
    {
        return Order::create(array_merge([
            'order_number' => 'ORD-TEST-0001',
            'customer_name' => 'Aisyah',
            'customer_phone' => '0123456789',
            'items_json' => [],
            'subtotal_sen' => 5000,
            'total_sen' => 5000,
            'currency' => 'RM',
            'payment_method' => 'duitnow_qr',
            'payment_status' => Order::PAYMENT_PENDING,
            'order_status' => Order::STATUS_NEW,
        ], $overrides));
    }

    public function test_admin_order_form_payload_without_reference_updates_status(): void
    {
        $order = $this->makeOrder(['payment_reference' => 'DN-123']);

        // Exactly the fields the admin orders form sends.
        $this->actingAs($this->editor)
            ->patch("/admin/orders/{$order->id}/status", [
                'order_status' => Order::STATUS_COMPLETED,
                'payment_status' => Order::PAYMENT_PAID,
            ])
            ->assertRedirect('/admin/orders')
            ->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(Order::STATUS_COMPLETED, $order->order_status);
        $this->assertSame(Order::PAYMENT_PAID, $order->payment_status);
        $this->assertSame('DN-123', $order->payment_reference);
        $this->assertNotNull($order->paid_at);
    }

    public function test_paid_at_is_kept_while_paid_and_cleared_otherwise(): void
    {
        $paidAt = now()->subDay()->startOfSecond();
        $order = $this->makeOrder(['payment_status' => Order::PAYMENT_PAID, 'paid_at' => $paidAt]);

        $this->actingAs($this->editor)->patch("/admin/orders/{$order->id}/status", [
            'order_status' => Order::STATUS_CONFIRMED,
            'payment_status' => Order::PAYMENT_PAID,
        ]);
        $this->assertTrue($paidAt->equalTo($order->refresh()->paid_at));

        $this->actingAs($this->editor)->patch("/admin/orders/{$order->id}/status", [
            'order_status' => Order::STATUS_CANCELLED,
            'payment_status' => Order::PAYMENT_REFUNDED,
        ]);
        $this->assertNull($order->refresh()->paid_at);
    }

    public function test_payment_reference_can_be_set_and_cleared(): void
    {
        $order = $this->makeOrder(['payment_reference' => 'OLD-REF']);

        $this->actingAs($this->editor)->patch("/admin/orders/{$order->id}/status", [
            'order_status' => Order::STATUS_NEW,
            'payment_status' => Order::PAYMENT_PENDING,
            'payment_reference' => 'NEW-REF',
        ]);
        $this->assertSame('NEW-REF', $order->refresh()->payment_reference);

        $this->actingAs($this->editor)->patch("/admin/orders/{$order->id}/status", [
            'order_status' => Order::STATUS_NEW,
            'payment_status' => Order::PAYMENT_PENDING,
            'payment_reference' => '',
        ]);
        $this->assertNull($order->refresh()->payment_reference);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\AddonManager;
use App\Support\Cms;
use App\Support\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cms::flushMemoryCache();
        AddonManager::flushCache();
        $this->seed();
    }

    public function test_notifications_are_restricted_to_super_admin_and_encrypt_secrets(): void
    {
        $editor = User::where('email', 'client@example.com')->firstOrFail();
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        // Client/Editor cannot see notification settings or hit test endpoints
        $this->actingAs($editor)->get('/admin/settings')
            ->assertOk()
            ->assertDontSee('notifications-section');

        $this->actingAs($editor)->post('/admin/settings/test-email')->assertForbidden();
        $this->actingAs($editor)->post('/admin/settings/test-telegram')->assertForbidden();

        // Client/Editor attempting to sneak notification fields in PUT /admin/settings is ignored
        $this->actingAs($editor)->put('/admin/settings', [
            'site_title' => 'Editor Title',
            'notifications_settings_present' => '1',
            'notify_email_mode' => 'smtp',
            'notify_smtp_password' => 'hijack-pass',
            'notify_telegram_enabled' => '1',
            'notify_telegram_token' => 'hijack-token',
        ])->assertRedirect('/admin/settings');

        Cms::flushMemoryCache();
        $this->assertSame('off', NotificationService::configSummary()['email_mode']);
        $this->assertFalse(NotificationService::configSummary()['telegram_enabled']);

        // Super Admin can configure SMTP + Telegram and secrets are stored encrypted
        $this->actingAs($admin)->get('/admin/settings')
            ->assertOk()
            ->assertSee('notifications-section');

        $this->actingAs($admin)->put('/admin/settings', [
            'site_title' => 'Mudah Studio',
            'active_theme' => 'starter',
            'site_locale' => 'en',
            'notifications_settings_present' => '1',
            'notify_on_contact' => '1',
            'notify_on_order' => '1',
            'notify_email_mode' => 'smtp',
            'notify_email_to' => 'owner@example.com',
            'notify_email_from' => 'noreply@example.com',
            'notify_smtp_host' => 'mail.example.com',
            'notify_smtp_port' => 465,
            'notify_smtp_encryption' => 'ssl',
            'notify_smtp_username' => 'noreply@example.com',
            'notify_smtp_password' => 'super-secret-smtp-123',
            'notify_telegram_enabled' => '1',
            'notify_telegram_token' => '999999:AAABBBCCC_secret_bot_token',
            'notify_telegram_chat_id' => '-1001234567890',
        ])->assertRedirect('/admin/settings');

        Cms::flushMemoryCache();
        $rawSmtpEnc = (string) Setting::where('key', 'notify_smtp_password_enc')->value('value');
        $rawTgEnc = (string) Setting::where('key', 'notify_telegram_token_enc')->value('value');

        $this->assertNotEmpty($rawSmtpEnc);
        $this->assertNotSame('super-secret-smtp-123', $rawSmtpEnc);
        $this->assertSame('super-secret-smtp-123', NotificationService::decryptedSmtpPassword());

        $this->assertNotEmpty($rawTgEnc);
        $this->assertNotSame('999999:AAABBBCCC_secret_bot_token', $rawTgEnc);
        $this->assertSame('999999:AAABBBCCC_secret_bot_token', NotificationService::decryptedTelegramToken());
    }

    public function test_contact_form_and_shop_order_trigger_email_and_telegram_and_fail_gracefully(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        NotificationService::saveConfig([
            'notify_on_contact' => true,
            'notify_on_order' => true,
            'notify_email_mode' => 'cpanel',
            'notify_email_to' => 'owner@example.com',
            'notify_telegram_enabled' => true,
            'notify_telegram_token' => '12345:TEST_TOKEN',
            'notify_telegram_chat_id' => '777888999',
        ]);
        Cms::flushMemoryCache();

        Mail::fake();
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 42]], 200),
        ]);

        // 1. Contact Form submission triggers both Email + Telegram
        $this->post('/cms-forms/contact-form', [
            'name' => 'Aiman Hakim',
            'email' => 'aiman@example.com',
            'phone' => '0123456789',
            'message' => 'Saya berminat untuk tempah website bisnes.',
        ])->assertRedirect();

        $this->assertDatabaseHas('form_submissions', ['addon_slug' => 'contact-form']);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.telegram.org/bot12345:TEST_TOKEN/sendMessage')
            && str_contains((string) ($req['text'] ?? ''), 'Aiman Hakim'));

        // 2. New Shop Order triggers both Email + Telegram
        $product = Product::query()->create([
            'name' => 'Kopi Gula Melaka',
            'slug' => 'kopi-gula-melaka',
            'price_sen' => 1850,
            'stock' => 10,
            'is_active' => true,
        ]);

        $this->postJson('/cms-shop/checkout', [
            'customer_name' => 'Siti Nurhaliza',
            'customer_phone' => '0198887766',
            'customer_email' => 'siti@example.com',
            'payment_method' => 'whatsapp',
            'items' => [
                ['product_id' => $product->id, 'qty' => 2],
            ],
        ])->assertOk()->assertJsonPath('ok', true);

        $this->assertDatabaseHas('orders', ['customer_name' => 'Siti Nurhaliza', 'total_sen' => 3700]);
        Http::assertSent(fn ($req) => str_contains((string) ($req['text'] ?? ''), 'Siti Nurhaliza')
            && str_contains((string) ($req['text'] ?? ''), 'Kopi Gula Melaka'));

        // 3. Super Admin Test Email & Test Telegram endpoints succeed
        $this->actingAs($admin)->post('/admin/settings/test-email')
            ->assertRedirect(route('admin.settings.edit').'#notifications-section')
            ->assertSessionHas('success');

        $this->actingAs($admin)->post('/admin/settings/test-telegram')
            ->assertRedirect(route('admin.settings.edit').'#notifications-section')
            ->assertSessionHas('success');

        // 4. Crash-proof safety: Telegram API 500 error MUST NOT break visitor Contact Form submission
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Unauthorized'], 401),
        ]);

        $this->post('/cms-forms/contact-form', [
            'name' => 'Resilient Visitor',
            'email' => 'visitor@example.com',
            'message' => 'Still saves even if Telegram is down.',
        ])->assertRedirect();

        $this->assertDatabaseCount('form_submissions', 2);
    }
}
